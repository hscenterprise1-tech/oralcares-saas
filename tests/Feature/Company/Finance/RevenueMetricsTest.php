<?php

use App\LeadStatus;
use App\Models\CommercialInvoice;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\SalesTarget;
use App\Models\User;
use App\QuotationStatus;
use App\Services\CRM\SalesTargetService;
use App\Services\Finance\CommercialReversalService;
use App\Services\Finance\PaymentRecorder;
use App\Services\Finance\RevenueMetrics;
use App\Services\FinanceWorkspaceService;
use App\UserType;
use Carbon\CarbonImmutable;

beforeEach(function () {
    Lead::forgetOrganizationRoles();

    $this->provider = Organization::factory()->provider()->create();
    $this->rep = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::MasterAdmin]);
    $this->month = CarbonImmutable::now()->startOfMonth();
});

function revenueWonDeal(array $values): Lead
{
    return Lead::factory()->create([
        'organization_id' => test()->provider->id,
        'assigned_user_id' => test()->rep->id,
        'status' => LeadStatus::Won,
        'expected_arr' => null,
        'expected_mrr' => null,
        ...$values,
    ]);
}

test('booked, invoiced, collected and outstanding are four separate figures', function () {
    $lead = revenueWonDeal(['expected_arr' => 60000]);
    $bill = CompanyQuotation::factory()->create([
        'organization_id' => $this->provider->id,
        'lead_id' => $lead->id,
        'status' => QuotationStatus::Approved,
        'subtotal' => 10000, 'discount' => 0, 'tax' => 1800, 'grand_total' => 11800,
    ]);
    app(PaymentRecorder::class)->record($bill, ['amount' => 4000, 'gateway' => 'cash'], $this->rep);

    $metrics = app(RevenueMetrics::class);
    $from = $this->month;
    $to = $this->month->endOfMonth();

    expect($metrics->bookedArr($from, $to))->toBe(60000.0)
        ->and($metrics->invoiced($from, $to))->toBe(0.0)
        ->and($metrics->collected($from, $to))->toBe(4000.0)
        ->and($metrics->outstanding())->toBe(7800.0);

    app(PaymentRecorder::class)->record($bill, ['amount' => 7800, 'gateway' => 'cash'], $this->rep);

    expect($metrics->invoiced($from, $to))->toBe(11800.0)
        ->and($metrics->collected($from, $to))->toBe(11800.0)
        ->and($metrics->outstanding())->toBe(0.0)
        ->and($metrics->bookedArr($from, $to))->toBe(60000.0);
});

test('a withdrawn or draft invoice is not invoiced revenue', function (string $status) {
    CommercialInvoice::create([
        'invoice_number' => 'INV-TEST-1', 'status' => $status,
        'amount' => 5000, 'tax_amount' => 0, 'discount_amount' => 0, 'final_amount' => 5000,
        'issued_at' => now(), 'due_date' => now()->addDays(7),
    ]);

    expect(app(RevenueMetrics::class)->invoiced($this->month, $this->month->endOfMonth()))->toBe(0.0);
})->with(['draft', 'cancelled', 'void']);

test('targets and incentives are measured on booked ARR, counting a deal priced by the month', function () {
    revenueWonDeal(['expected_arr' => 60000]);
    revenueWonDeal(['expected_mrr' => 1000]);
    SalesTarget::create([
        'organization_id' => $this->provider->id,
        'user_id' => $this->rep->id,
        'period_month' => $this->month->toDateString(),
        'target_revenue' => 70000,
        'incentive_commission_percent' => 10,
    ]);

    $row = app(SalesTargetService::class)->progress($this->provider->id, $this->month)->firstWhere('user_id', $this->rep->id);

    expect($row['won_revenue'])->toBe(72000.0)
        ->and($row['incentive']['earned'])->toBe(7200.0)
        ->and(app(RevenueMetrics::class)->bookedArr($this->month, $this->month->endOfMonth()))->toBe(72000.0);
});

test('the invoices header counts a part-paid bill as collected and as still owed', function () {
    $bill = CompanyQuotation::factory()->create([
        'organization_id' => $this->provider->id,
        'lead_id' => revenueWonDeal(['expected_arr' => 60000])->id,
        'status' => QuotationStatus::Approved,
        'subtotal' => 10000, 'discount' => 0, 'tax' => 1800, 'grand_total' => 11800,
    ]);
    app(PaymentRecorder::class)->record($bill, ['amount' => 5000, 'gateway' => 'upi'], $this->rep);
    $last = app(PaymentRecorder::class)->record($bill, ['amount' => 6800, 'gateway' => 'upi'], $this->rep);
    app(CommercialReversalService::class)->void($last, 'Entered on the wrong bill', $this->rep);

    $kpi = app(FinanceWorkspaceService::class)->getInvoicesPayload([])['kpi'];

    expect($kpi['total_invoiced'])->toBe(11800.0)
        ->and($kpi['paid_amount'])->toBe(5000.0)
        ->and($kpi['outstanding_amount'])->toBe(6800.0);
});

test('a voided payment is no longer money received on its invoice', function () {
    $bill = CompanyQuotation::factory()->create([
        'organization_id' => $this->provider->id,
        'lead_id' => revenueWonDeal(['expected_arr' => 60000])->id,
        'status' => QuotationStatus::Approved,
        'subtotal' => 10000, 'discount' => 0, 'tax' => 1800, 'grand_total' => 11800,
    ]);
    $payment = app(PaymentRecorder::class)->record($bill, ['amount' => 11800, 'gateway' => 'cash'], $this->rep);
    app(CommercialReversalService::class)->void($payment, 'Entered on the wrong bill', $this->rep);

    $invoice = app(FinanceWorkspaceService::class)->getInvoicesPayload([])['invoices']->getCollection()->sole();

    expect($invoice->net_paid)->toBe(0.0)
        ->and(app(RevenueMetrics::class)->collected($this->month, $this->month->endOfMonth()))->toBe(0.0)
        ->and(app(RevenueMetrics::class)->outstanding())->toBe(11800.0);
});
