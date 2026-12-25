<?php

declare(strict_types=1);

use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\SubscriptionOrder;
use App\QuotationStatus;
use App\Services\Finance\CollectionsService;
use App\Services\Finance\RevenueMetrics;
use App\SubscriptionOrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| What is owed, added up by the database, against the list it replaces
|--------------------------------------------------------------------------
|
| CollectionsService::outstanding() builds a row per debt in memory; summary() answers the same
| sums in one query. Every figure that moved onto the summary (the Dashboard, Finance, Reports
| and the Command Center) is only as true as that equality, so it is held here against the list,
| written the way the figures were first computed.
|
*/

beforeEach(function () {
    Lead::forgetOrganizationRoles();
    $this->provider = Organization::factory()->provider()->create();
    $this->lead = Lead::factory()->create(['organization_id' => $this->provider->id]);
});

/** A bill the company agreed and is owed on, with money already received against it. */
function collectionsBill(float $total, float $received = 0.0, ?string $dueOn = null, int $raisedDaysAgo = 0, QuotationStatus $status = QuotationStatus::Approved): CompanyQuotation
{
    $bill = CompanyQuotation::factory()->create([
        'organization_id' => test()->provider->id,
        'lead_id' => test()->lead->id,
        'status' => $status,
        'subtotal' => $total, 'discount' => 0, 'tax' => 0, 'grand_total' => $total,
        'valid_until' => $dueOn,
        'created_at' => now()->subDays($raisedDaysAgo),
    ]);

    if ($received > 0) {
        Payment::factory()->create(['company_quotation_id' => $bill->id, 'lead_id' => test()->lead->id, 'amount' => $received, 'status' => 'successful']);
    }

    return $bill;
}

/** An invoice raised on its own (no bill behind it) or standing behind a bill, with payments of each kind against it. */
function collectionsInvoice(float $final, string $status = 'issued', ?string $dueOn = null, int $raisedDaysAgo = 0, ?CompanyQuotation $bill = null, array $payments = []): CommercialInvoice
{
    $invoice = CommercialInvoice::create([
        'invoice_number' => 'INV-'.fake()->unique()->numerify('#####'),
        'company_quotation_id' => $bill?->id,
        'status' => $status, 'amount' => $final, 'final_amount' => $final, 'tax_amount' => 0, 'taxable_amount' => $final,
        'due_date' => $dueOn ?? now()->toDateString(), 'issued_at' => now()->subDays($raisedDaysAgo),
    ]);
    $invoice->forceFill(['created_at' => now()->subDays($raisedDaysAgo)])->save();

    foreach ($payments as $type => $amount) {
        CommercialPayment::create(['commercial_invoice_id' => $invoice->id, 'amount' => $amount, 'payment_method' => 'upi', 'payment_type' => $type, 'paid_at' => now(), 'transaction_reference' => 'T-'.fake()->unique()->numerify('####')]);
    }

    return $invoice;
}

/** The figures from the list, computed the way the Dashboard first did. */
function collectionsFromList(CollectionsService $collections): array
{
    $debts = $collections->outstanding();
    $now = CarbonImmutable::now();
    $late = $debts->filter(fn (array $debt) => $debt['due_on'] !== null && $debt['due_on']->toDateString() < now()->toDateString());
    $owedBetween = fn (?CarbonImmutable $after, ?CarbonImmutable $upTo): float => round((float) $debts
        ->filter(fn (array $debt) => ($after === null || $debt['raised_at']?->gt($after)) && ($upTo === null || $debt['raised_at']?->lte($upTo)))
        ->sum('amount'), 2);

    /* By due date, as Finance → Overview always bucketed them: days late counted from the start of today. */
    $today = now()->startOfDay();
    $due = ['current' => 0.0, '1_30' => 0.0, '31_60' => 0.0, '61_90' => 0.0, 'over_90' => 0.0, 'undated' => 0.0];

    foreach ($debts as $debt) {
        if (! $debt['due_on']) {
            $due['undated'] += $debt['amount'];

            continue;
        }

        $daysLate = (int) $today->diffInDays(Carbon\Carbon::parse($debt['due_on'])->startOfDay(), false);

        $due[match (true) {
            $daysLate >= 0 => 'current',
            $daysLate >= -30 => '1_30',
            $daysLate >= -60 => '31_60',
            $daysLate >= -90 => '61_90',
            default => 'over_90',
        }] += $debt['amount'];
    }

    return [
        'count' => $debts->count(),
        'amount' => round((float) $debts->sum('amount'), 2),
        'late' => $late->count(),
        'late_amount' => round((float) $late->sum('amount'), 2),
        'raised' => [
            'under_30' => $owedBetween($now->subDays(30), null),
            'from_30_to_60' => $owedBetween($now->subDays(60), $now->subDays(30)),
            'over_60' => $owedBetween(null, $now->subDays(60)),
        ],
        'due' => array_map(fn (float $value) => round($value, 2), $due),
    ];
}

it('adds up a book with nothing owed to nothing', function () {
    $summary = app(CollectionsService::class)->summary();

    expect($summary)->toBe([
        'count' => 0, 'amount' => 0.0, 'late' => 0, 'late_amount' => 0.0,
        'raised' => ['under_30' => 0.0, 'from_30_to_60' => 0.0, 'over_60' => 0.0],
        'due' => ['current' => 0.0, '1_30' => 0.0, '31_60' => 0.0, '61_90' => 0.0, 'over_90' => 0.0, 'undated' => 0.0],
    ]);
});

it('puts every debt in the due-date bucket Finance always put it in, at every boundary', function () {
    $bill = fn (float $amount, ?int $daysFromToday) => collectionsBill($amount, 0, $daysFromToday === null ? null : now()->addDays($daysFromToday)->toDateString(), 1);

    /* Due today and in the future are current; each of the late edges falls on one side only. */
    $bill(1, 0);
    $bill(2, 9);
    $bill(4, -1);
    $bill(8, -30);
    $bill(16, -31);
    $bill(32, -60);
    $bill(64, -61);
    $bill(128, -90);
    $bill(256, -91);
    $bill(512, null);
    collectionsInvoice(1024, 'issued', now()->subDays(45)->toDateString(), 50);

    $due = app(CollectionsService::class)->summary()['due'];

    expect($due)->toBe(['current' => 3.0, '1_30' => 12.0, '31_60' => 1024.0 + 48.0, '61_90' => 192.0, 'over_90' => 256.0, 'undated' => 512.0])
        ->and(app(CollectionsService::class)->summary())->toEqual(collectionsFromList(app(CollectionsService::class)));
});

it('adds up exactly what the list adds up, over every kind of debt', function () {
    $today = now()->toDateString();

    /* Bills: unpaid and late, part-paid and not yet due, undated, overpaid (owes nothing), and one rejected. */
    collectionsBill(11800, 0, now()->subDays(10)->toDateString(), 5);
    collectionsBill(24000, 6500.5, now()->addDays(20)->toDateString(), 40);
    collectionsBill(9000.25, 0, null, 75);
    collectionsBill(5000, 5200, $today, 3);
    collectionsBill(7000, 0, $today, 2, QuotationStatus::Rejected);

    /* A bill paid to the last paisa owes nothing, and an almost-paid one owes only what is left. */
    collectionsBill(3000, 3000, now()->subDays(2)->toDateString(), 90);
    collectionsBill(3000.75, 3000, now()->subDays(2)->toDateString(), 90);

    /* Invoices on their own: unpaid, part-paid, one reduced by a refund, one never sent, one withdrawn, one settled. */
    collectionsInvoice(15000, 'issued', now()->subDays(45)->toDateString(), 50);
    collectionsInvoice(8000, 'issued', now()->addDays(5)->toDateString(), 1, null, ['payment' => 3000]);
    collectionsInvoice(6000, 'partially_paid', null, 65, null, ['payment' => 6000, 'refund' => 1500]);
    collectionsInvoice(4000, 'draft', null, 1);
    collectionsInvoice(4000, 'cancelled', null, 1);
    collectionsInvoice(4000, 'paid', null, 1, null, ['payment' => 4000]);

    $from = collectionsFromList(app(CollectionsService::class));

    expect($from['count'])->toBeGreaterThanOrEqual(6)
        ->and(app(CollectionsService::class)->summary())->toEqual($from);
});

it('does not count an invoice twice when a bill still stands behind it, and counts it once the bill is settled', function () {
    $open = collectionsBill(10000, 2500, now()->subDay()->toDateString(), 4);
    collectionsInvoice(10000, 'issued', now()->subDay()->toDateString(), 4, $open);

    $closed = collectionsBill(5000, 5000, null, 4);
    collectionsInvoice(5000, 'issued', now()->subDay()->toDateString(), 4, $closed, ['payment' => 1000]);

    $summary = app(CollectionsService::class)->summary();

    /* The open bill counts as a bill (7,500 left); the invoice behind it adds nothing. The closed bill's invoice is a debt of 4,000. */
    expect($summary['count'])->toBe(2)
        ->and($summary['amount'])->toBe(11500.0)
        ->and($summary)->toEqual(collectionsFromList(app(CollectionsService::class)));
});

it('counts a bill that a renewal order is waiting on, and one voided payment away from being owed again', function () {
    $waiting = collectionsBill(12000, 0, now()->addDays(3)->toDateString(), 1, QuotationStatus::Draft);
    SubscriptionOrder::factory()->create(['organization_id' => Organization::factory()->customer()->create()->id, 'company_quotation_id' => $waiting->id, 'status' => SubscriptionOrderStatus::AwaitingPayment]);

    $reopened = collectionsBill(8000, 0, now()->subDays(3)->toDateString(), 20);
    Payment::factory()->create(['company_quotation_id' => $reopened->id, 'lead_id' => $this->lead->id, 'amount' => 8000, 'status' => 'voided']);

    $summary = app(CollectionsService::class)->summary();

    expect($summary['count'])->toBe(2)
        ->and($summary['amount'])->toBe(20000.0)
        ->and($summary['late'])->toBe(1)
        ->and($summary['late_amount'])->toBe(8000.0)
        ->and($summary)->toEqual(collectionsFromList(app(CollectionsService::class)));
});

it('puts every debt in exactly one age bucket and leaves the bucket sums adding up to the total', function () {
    collectionsBill(1000, 0, null, 0);
    collectionsBill(2000, 0, null, 29);
    collectionsBill(4000, 0, null, 31);
    collectionsBill(8000, 0, null, 59);
    collectionsBill(16000, 0, null, 61);
    collectionsInvoice(32000, 'issued', null, 400);

    $summary = app(CollectionsService::class)->summary();

    expect($summary['raised']['under_30'])->toBe(3000.0)
        ->and($summary['raised']['from_30_to_60'])->toBe(12000.0)
        ->and($summary['raised']['over_60'])->toBe(48000.0)
        ->and(array_sum($summary['raised']))->toBe($summary['amount'])
        ->and($summary)->toEqual(collectionsFromList(app(CollectionsService::class)));
});

it('feeds every figure that reads what is owed from the one definition', function () {
    collectionsBill(11800, 4000, now()->subDays(2)->toDateString(), 10);
    collectionsInvoice(6000, 'issued', now()->subDays(9)->toDateString(), 15);

    $collections = app(CollectionsService::class);
    $totals = $collections->totals();
    $summary = $collections->summary();

    expect($totals)->toBe(['count' => $summary['count'], 'amount' => $summary['amount'], 'late' => $summary['late'], 'late_amount' => $summary['late_amount']])
        ->and(app(RevenueMetrics::class)->outstanding())->toBe($summary['amount'])
        ->and($summary['amount'])->toBe(13800.0);
});

it('answers from one query, whatever the number of bills, and holds none of them in memory', function () {
    foreach (range(1, 40) as $n) {
        collectionsBill(1000 + $n, $n % 3 === 0 ? 500 : 0, now()->addDays($n - 20)->toDateString(), $n);
    }

    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    app(CollectionsService::class)->summary();

    expect($queries)->toBe(1);
});

it('answers every call inside a sharing block from the first, and reads afresh outside one', function () {
    collectionsBill(5000, 0, null, 1);
    $collections = app(CollectionsService::class);
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $collections->sharingSummary(function () use ($collections) {
        $collections->summary();
        $collections->totals();
        $collections->summary();
    });
    $inside = $queries;

    $collections->summary();
    $collections->summary();

    expect($inside)->toBe(1)
        ->and($queries)->toBe(3);
});
