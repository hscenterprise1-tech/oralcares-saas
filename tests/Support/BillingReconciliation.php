<?php

namespace Tests\Support;

use App\Models\PatientBilling;
use App\Services\Billing\DayClosing;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * One money story told to every place the clinic reads its money from, and
 * the figures each place must show after every step.
 *
 * The same scenario runs on SQLite (HTTP test requests) and on MySQL (each
 * action a real request in its own worker process); only how a step is done
 * differs. Afterwards both read the bills, the Billing summary, the
 * collection report, the day's cash closing figures and the raw rows, and
 * every one must agree with the hand-worked expectation, so no payment or
 * refund is counted twice or missed by any of them.
 *
 * Amounts are whole rupees: paise-exact comparisons need no tolerance.
 */
final class BillingReconciliation
{
    /**
     * Each step: what is done, and the books after it (cumulative, whole clinic).
     *
     * `bill` is `main` (₹1,000, paid two ways) or `other` (₹600, paid one way).
     *
     * @return list<array<string, mixed>>
     */
    public static function steps(): array
    {
        return [
            ['say' => 'two bills raised', 'do' => 'bills',
                'billed' => 1600, 'collected' => 0, 'refunded' => 0, 'outstanding' => 1600, 'cash' => ['collected' => 0, 'returned' => 0],
                'main' => ['paid' => 0, 'refunded' => 0, 'outstanding' => 1000, 'status' => 'pending']],
            ['say' => 'main: part payment, cash', 'do' => 'pay', 'bill' => 'main', 'amount' => 400, 'method' => 'cash', 'key' => 'recon-pay-0001',
                'billed' => 1600, 'collected' => 400, 'refunded' => 0, 'outstanding' => 1200, 'cash' => ['collected' => 400, 'returned' => 0],
                'main' => ['paid' => 400, 'refunded' => 0, 'outstanding' => 600, 'status' => 'partially_paid']],
            ['say' => 'main: part payment, UPI', 'do' => 'pay', 'bill' => 'main', 'amount' => 300, 'method' => 'upi', 'key' => 'recon-pay-0002',
                'billed' => 1600, 'collected' => 700, 'refunded' => 0, 'outstanding' => 900, 'cash' => ['collected' => 700, 'returned' => 0],
                'main' => ['paid' => 700, 'refunded' => 0, 'outstanding' => 300, 'status' => 'partially_paid']],
            ['say' => 'main: the first payment sent again (answer lost): nothing changes', 'do' => 'pay', 'bill' => 'main', 'amount' => 400, 'method' => 'cash', 'key' => 'recon-pay-0001',
                'billed' => 1600, 'collected' => 700, 'refunded' => 0, 'outstanding' => 900, 'cash' => ['collected' => 700, 'returned' => 0],
                'main' => ['paid' => 700, 'refunded' => 0, 'outstanding' => 300, 'status' => 'partially_paid']],
            ['say' => 'main was paid two ways: a refund naming no method is refused', 'do' => 'refund', 'bill' => 'main', 'amount' => 100, 'method' => null, 'key' => 'recon-ref-0001', 'refused' => true,
                'billed' => 1600, 'collected' => 700, 'refunded' => 0, 'outstanding' => 900, 'cash' => ['collected' => 700, 'returned' => 0],
                'main' => ['paid' => 700, 'refunded' => 0, 'outstanding' => 300, 'status' => 'partially_paid']],
            ['say' => 'main: partial refund, UPI chosen', 'do' => 'refund', 'bill' => 'main', 'amount' => 100, 'method' => 'upi', 'key' => 'recon-ref-0002',
                'billed' => 1600, 'collected' => 700, 'refunded' => 100, 'outstanding' => 900, 'cash' => ['collected' => 700, 'returned' => 100],
                'main' => ['paid' => 700, 'refunded' => 100, 'outstanding' => 300, 'status' => 'partially_paid']],
            ['say' => 'main: the same refund sent again: nothing changes', 'do' => 'refund', 'bill' => 'main', 'amount' => 100, 'method' => 'upi', 'key' => 'recon-ref-0002',
                'billed' => 1600, 'collected' => 700, 'refunded' => 100, 'outstanding' => 900, 'cash' => ['collected' => 700, 'returned' => 100],
                'main' => ['paid' => 700, 'refunded' => 100, 'outstanding' => 300, 'status' => 'partially_paid']],
            ['say' => 'main: partial refund, cash chosen', 'do' => 'refund', 'bill' => 'main', 'amount' => 50, 'method' => 'cash', 'key' => 'recon-ref-0003',
                'billed' => 1600, 'collected' => 700, 'refunded' => 150, 'outstanding' => 900, 'cash' => ['collected' => 700, 'returned' => 150],
                'main' => ['paid' => 700, 'refunded' => 150, 'outstanding' => 300, 'status' => 'partially_paid']],
            ['say' => 'main: the balance is paid, cash: bill is paid', 'do' => 'pay', 'bill' => 'main', 'amount' => 300, 'method' => 'cash', 'key' => 'recon-pay-0003',
                'billed' => 1600, 'collected' => 1000, 'refunded' => 150, 'outstanding' => 600, 'cash' => ['collected' => 1000, 'returned' => 150],
                'main' => ['paid' => 1000, 'refunded' => 150, 'outstanding' => 0, 'status' => 'paid']],
            ['say' => 'main: a refund of more than was kept is refused', 'do' => 'refund', 'bill' => 'main', 'amount' => 851, 'method' => 'cash', 'key' => 'recon-ref-0004', 'refused' => true,
                'billed' => 1600, 'collected' => 1000, 'refunded' => 150, 'outstanding' => 600, 'cash' => ['collected' => 1000, 'returned' => 150],
                'main' => ['paid' => 1000, 'refunded' => 150, 'outstanding' => 0, 'status' => 'paid']],
            ['say' => 'main: full refund of what is left, cash chosen', 'do' => 'refund', 'bill' => 'main', 'amount' => 850, 'method' => 'cash', 'key' => 'recon-ref-0005',
                'billed' => 1600, 'collected' => 1000, 'refunded' => 1000, 'outstanding' => 600, 'cash' => ['collected' => 1000, 'returned' => 1000],
                'main' => ['paid' => 1000, 'refunded' => 1000, 'outstanding' => 0, 'status' => 'refunded']],
            ['say' => 'other: part payment, UPI', 'do' => 'pay', 'bill' => 'other', 'amount' => 300, 'method' => 'upi', 'key' => 'recon-pay-0004',
                'billed' => 1600, 'collected' => 1300, 'refunded' => 1000, 'outstanding' => 300, 'cash' => ['collected' => 1300, 'returned' => 1000],
                'main' => ['paid' => 1000, 'refunded' => 1000, 'outstanding' => 0, 'status' => 'refunded']],
            ['say' => 'other: the balance, UPI: bill is paid', 'do' => 'pay', 'bill' => 'other', 'amount' => 300, 'method' => 'upi', 'key' => 'recon-pay-0005',
                'billed' => 1600, 'collected' => 1600, 'refunded' => 1000, 'outstanding' => 0, 'cash' => ['collected' => 1600, 'returned' => 1000],
                'main' => ['paid' => 1000, 'refunded' => 1000, 'outstanding' => 0, 'status' => 'refunded']],
            ['say' => 'other was paid one way (UPI): a refund naming no method is returned by it', 'do' => 'refund', 'bill' => 'other', 'amount' => 60, 'method' => null, 'key' => 'recon-ref-0006',
                'billed' => 1600, 'collected' => 1600, 'refunded' => 1060, 'outstanding' => 0, 'cash' => ['collected' => 1600, 'returned' => 1060],
                'main' => ['paid' => 1000, 'refunded' => 1000, 'outstanding' => 0, 'status' => 'refunded']],
        ];
    }

    /** What each method took in and returned by the end of the story. */
    public const FINAL_METHODS = ['cash' => ['collected' => 700.0, 'returned' => 900.0], 'upi' => ['collected' => 900.0, 'returned' => 160.0]];

    /**
     * Read every surface.
     *
     * @return array{rows: array<string, float>, bills: array<string, mixed>, summary: array<string, mixed>, revenue: array<string, mixed>, day: array<string, mixed>}
     */
    public static function read(TestCase $test, ReceptionFixture $f, string $date): array
    {
        $owner = fn () => $test->actingAs($f->owner)->withSession(withOwnerMode($f->session));
        $props = function (string $url) use ($owner): array {
            $props = [];
            $owner()->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$props) {
                $props = $page->toArray()['props'];
            });

            return $props;
        };
        $range = "from={$date}&to={$date}";

        $revenue = [];
        foreach ($props("/clinic/reports?report=finance_revenue&{$range}")['result']['summary'] as $card) {
            $revenue[$card['label']] = (float) $card['value'];
        }

        return [
            'rows' => [
                'collected' => round((float) DB::table('patient_billing_payments')->where('status', 'successful')->sum('amount'), 2),
                'refunded' => round((float) DB::table('patient_billing_refunds')->sum('amount'), 2),
            ],
            'bills' => $props("/clinic/billing?{$range}")['totals'],
            'summary' => $props("/clinic/billing/summary?{$range}")['summary'],
            'revenue' => $revenue,
            'day' => app(DayClosing::class)->summary($f->clinic, $f->branch, $date),
        ];
    }

    /**
     * Every surface shows the step's expected books, and the rows beneath them.
     *
     * @param  array<string, mixed>  $step
     */
    public static function assertAgrees(array $step, array $surfaces, PatientBilling $main): void
    {
        $label = $step['say'];
        $same = fn ($actual, $expected, string $what) => expect(round((float) $actual, 2))->toEqual(round((float) $expected, 2), "{$what} after: {$label}");

        $same($surfaces['rows']['collected'], $step['collected'], 'rows collected');
        $same($surfaces['rows']['refunded'], $step['refunded'], 'rows refunded');

        $same($surfaces['bills']['billed'], $step['billed'], 'bills list billed');
        $same($surfaces['bills']['collected'], $step['collected'], 'bills list collected');
        $same($surfaces['bills']['refunded'], $step['refunded'], 'bills list refunded');
        $same($surfaces['bills']['outstanding'], $step['outstanding'], 'bills list outstanding');

        $figures = $surfaces['summary']['figures'];
        $same($figures['billed'], $step['billed'], 'summary billed');
        $same($figures['collected'], $step['collected'], 'summary collected');
        $same($figures['refunded'], $step['refunded'], 'summary refunded');
        $same($figures['net_collected'], $step['collected'] - $step['refunded'], 'summary net collected');
        $same($figures['outstanding'], $step['outstanding'], 'summary outstanding');
        $same(collect($surfaces['summary']['by_method'])->sum('total'), $step['collected'], 'summary by method');

        $same($surfaces['revenue']['Collected'], $step['collected'], 'collection report collected');
        $same($surfaces['revenue']['Refunded'], $step['refunded'], 'collection report refunded');
        $same($surfaces['revenue']['Net collected'], $step['collected'] - $step['refunded'], 'collection report net');

        $day = $surfaces['day'];
        $same($day['totals']['collected'], $step['cash']['collected'], 'day closing collected');
        $same($day['totals']['returned'], $step['cash']['returned'], 'day closing returned');
        $same($day['totals']['net'], $step['cash']['collected'] - $step['cash']['returned'], 'day closing net');
        // Per method, the figures add up to the totals: no refund is in two methods, none in none.
        $same(collect($day['methods'])->sum('returned'), $step['cash']['returned'], 'day closing returned by method');
        $same(collect($day['methods'])->sum('net'), $step['cash']['collected'] - $step['cash']['returned'], 'day closing net by method');

        $bill = $main->fresh();
        expect(round((float) $bill->paid_amount, 2))->toEqual((float) $step['main']['paid'], "main bill paid after: {$label}")
            ->and(round((float) $bill->refunded_amount, 2))->toEqual((float) $step['main']['refunded'], "main bill refunded after: {$label}")
            ->and(round((float) $bill->outstanding_balance, 2))->toEqual((float) $step['main']['outstanding'], "main bill outstanding after: {$label}")
            ->and($bill->status->value)->toBe($step['main']['status'], "main bill status after: {$label}");
    }
}
