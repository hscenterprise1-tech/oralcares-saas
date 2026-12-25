<?php

namespace App\Services\Billing;

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\DailyCashClosing;
use App\Models\SecurityAuditLog;
use App\PaymentMethod;
use App\Services\Security\SecurityAudit;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Closing the day at a branch: the ledger's own figures for the day (money
 * received less money returned, by method) set beside the cash the desk
 * counted. It records the count and any difference with its reason; it moves
 * no money and never changes a bill or a payment.
 *
 * A reviewer may approve a closing, correct the cash counted, or reopen the day
 * to be closed again. Each step is written to the security audit with the
 * figures it replaced.
 */
class DayClosing
{
    /** A day can be closed (late) for this many days back. */
    public const WINDOW_DAYS = 7;

    /** The audit events of a closing's life, and how each reads. */
    private const EVENTS = [
        'billing.day_closed' => 'Closed',
        'billing.day_reclosed' => 'Closed again',
        'billing.day_approved' => 'Approved',
        'billing.day_corrected' => 'Corrected',
        'billing.day_reopened' => 'Reopened',
    ];

    public function __construct(protected SecurityAudit $audit) {}

    /**
     * The day's figures from the ledger, and its closing if there is one.
     *
     * @return array<string, mixed>
     */
    public function summary(Clinic $clinic, Branch $branch, ?string $date = null): array
    {
        $date ??= ClinicClock::now()->toDateString();
        [$from, $to] = $this->window($date);

        $received = DB::table('patient_billing_payments')->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)->where('status', 'successful')
            ->where('paid_at', '>=', $from)->where('paid_at', '<', $to)
            ->selectRaw('payment_method, count(*) as count, coalesce(sum(amount), 0) as total')->groupBy('payment_method')->get()->keyBy('payment_method');
        // A refund returns money by the method it names, or else by the method the payment came in by.
        // Refunds recorded before a method was always kept fall back to the one way the bill was paid; where it was paid
        // several ways nothing is assumed, and the refund is listed apart as "Method not recorded".
        $method = "coalesce(r.payment_method, p.payment_method, (select case when count(distinct lp.payment_method) = 1 then max(lp.payment_method) end from patient_billing_payments lp where lp.patient_billing_id = r.patient_billing_id and lp.status = 'successful'))";
        $refunds = DB::table('patient_billing_refunds as r')->leftJoin('patient_billing_payments as p', 'p.id', '=', 'r.patient_billing_payment_id')
            ->where('r.clinic_id', $clinic->id)->where('r.branch_id', $branch->id)->where('r.created_at', '>=', $from)->where('r.created_at', '<', $to)
            ->selectRaw($method.' as method, r.amount as amount');
        $returned = DB::query()->fromSub($refunds, 'refunded')->selectRaw('method, coalesce(sum(amount), 0) as total')->groupBy('method')->get()->keyBy('method');

        // Advances are money in the drawer the day they are taken; paying a bill out of one later moves no money.
        $advances = DB::table('patient_advances')->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->selectRaw('payment_method, kind, count(*) as count, coalesce(sum(amount), 0) as total')->groupBy('payment_method', 'kind')->get();
        $advance = fn (string $method, string $kind) => $advances->first(fn ($row) => $row->payment_method === $method && $row->kind === $kind);

        $methods = collect(PaymentMethod::cases())->reject(fn (PaymentMethod $method) => $method === PaymentMethod::Advance)->map(function (PaymentMethod $method) use ($received, $returned, $advance) {
            $deposits = $advance($method->value, 'deposit');
            $in = round((float) ($received[$method->value]->total ?? 0) + (float) ($deposits->total ?? 0), 2);
            $out = round((float) ($returned[$method->value]->total ?? 0) + (float) ($advance($method->value, 'return')->total ?? 0), 2);

            return ['method' => $method->value, 'label' => $method->label(), 'collected' => $in, 'returned' => $out, 'net' => round($in - $out, 2), 'count' => (int) ($received[$method->value]->count ?? 0) + (int) ($deposits->count ?? 0)];
        })->filter(fn (array $row) => $row['collected'] > 0 || $row['returned'] > 0)->values()->all();

        $unrecorded = round((float) ($returned->first(fn ($row) => $row->method === null)?->total ?? 0), 2);
        if ($unrecorded > 0) {
            $methods[] = ['method' => 'unrecorded', 'label' => 'Method not recorded', 'collected' => 0.0, 'returned' => $unrecorded, 'net' => -$unrecorded, 'count' => 0];
        }

        $closing = $this->closingOn($branch, $date);
        $after = $closing && $closing->reopened_at === null
            ? DB::table('patient_billing_payments')->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)->where('status', 'successful')
                ->where('paid_at', '>=', $from)->where('paid_at', '<', $to)->where('payment_method', '!=', PaymentMethod::Advance->value)->where('created_at', '>', $closing->closed_at)->count()
                + DB::table('patient_advances')->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)->where('created_at', '>=', $from)->where('created_at', '<', $to)->where('created_at', '>', $closing->closed_at)->count()
            : 0;

        return [
            'date' => $date,
            'methods' => $methods,
            'totals' => [
                'collected' => round(array_sum(array_column($methods, 'collected')), 2),
                'returned' => round(array_sum(array_column($methods, 'returned')), 2),
                'net' => round(array_sum(array_column($methods, 'net')), 2),
                'payments' => (int) array_sum(array_column($methods, 'count')),
            ],
            'expected_cash' => round((float) (collect($methods)->firstWhere('method', PaymentMethod::Cash->value)['net'] ?? 0), 2),
            'closing' => $closing ? $this->present($closing) : null,
            'history' => $closing ? $this->history($closing) : [],
            // Money recorded for that day after it was closed: the closing no longer covers it.
            'after_closing' => $after,
            'recent' => DailyCashClosing::query()->withoutGlobalScopes()->where('branch_id', $branch->id)->with(['closer:id,name', 'reviewer:id,name'])
                ->orderByDesc('business_date')->limit(7)->get()->map(fn (DailyCashClosing $row) => $this->present($row))->all(),
        ];
    }

    /**
     * Close the day: the counted cash against what the ledger expects, with the
     * reason when they differ. A reopened day is closed again on the same
     * record, against the ledger as it stands now.
     *
     * @return array<string, mixed>
     */
    public function close(Clinic $clinic, Branch $branch, string $date, float $countedCash, ?string $notes, ?ClinicEmployee $by, float $openingCash = 0): array
    {
        $today = ClinicClock::now()->startOfDay();
        $day = CarbonImmutable::parse($date, ClinicClock::timezone())->startOfDay();
        if ($day->greaterThan($today)) {
            throw new InvalidArgumentException('A day that has not come cannot be closed.');
        }
        [$counted, $opening] = $this->paise($countedCash, $openingCash);

        return DB::transaction(function () use ($clinic, $branch, $date, $day, $today, $counted, $opening, $notes, $by) {
            // The branch row serialises two desks closing the same day.
            Branch::query()->withoutGlobalScopes()->whereKey($branch->id)->lockForUpdate()->firstOrFail();
            $row = $this->closingOn($branch, $date);
            if ($row && $row->reopened_at === null) {
                throw new DomainException('This day is already closed.');
            }
            // A day a reviewer reopened may be closed again however old it is.
            if (! $row && $day->lessThan($today->subDays(self::WINDOW_DAYS))) {
                throw new InvalidArgumentException('That day is too far back to close from here.');
            }
            $summary = $this->summary($clinic, $branch, $date);
            // The drawer should hold what it started with plus the day's cash.
            $expected = $opening + (int) round($summary['expected_cash'] * 100);
            $figures = $this->figures($expected, $counted, $opening, $notes) + [
                'methods' => $summary['methods'], 'payments_count' => $summary['totals']['payments'], 'closed_by' => $by?->id, 'closed_at' => now(),
            ];

            if ($row) {
                $before = $this->snapshot($row);
                $row->update($figures + ['reviewed_by' => null, 'reviewed_at' => null, 'reopened_by' => null, 'reopened_at' => null]);
                $this->record('billing.day_reclosed', $row, ['before' => $before, 'after' => $this->snapshot($row)]);
            } else {
                try {
                    $row = DailyCashClosing::query()->create($figures + ['clinic_id' => $clinic->id, 'branch_id' => $branch->id, 'business_date' => $date]);
                } catch (QueryException) {
                    throw new DomainException('This day is already closed.');
                }
                $this->record('billing.day_closed', $row, ['after' => $this->snapshot($row)]);
            }

            return $this->present($row->load('closer:id,name'));
        });
    }

    /**
     * A reviewer has checked the closing. Whoever closed a day does not
     * approve it, unless they are the owner.
     */
    public function approve(DailyCashClosing $closing, ?ClinicEmployee $by, bool $isOwner): void
    {
        $this->change($closing, function (DailyCashClosing $row) use ($by, $isOwner) {
            if ($row->reviewed_at !== null) {
                throw new DomainException('This closing is already approved.');
            }
            if (! $isOwner && $by !== null && (int) $row->closed_by === (int) $by->id) {
                throw new DomainException('Someone else must approve a day you closed yourself.');
            }
            $row->update(['reviewed_by' => $by?->id, 'reviewed_at' => now()]);
            $this->record('billing.day_approved', $row, ['after' => $this->snapshot($row)]);
        });
    }

    /** Send the day back to be closed again. */
    public function reopen(DailyCashClosing $closing, ?ClinicEmployee $by, string $reason): void
    {
        $this->change($closing, function (DailyCashClosing $row) use ($by, $reason) {
            $before = $this->snapshot($row);
            $row->update(['reopened_by' => $by?->id, 'reopened_at' => now(), 'reviewed_by' => null, 'reviewed_at' => null]);
            $this->record('billing.day_reopened', $row, ['reason' => $reason, 'before' => $before]);
        });
    }

    /**
     * Put right the cash counted or started with. The day's payments stay as
     * the closing found them; a correction needs approving again.
     */
    public function correct(DailyCashClosing $closing, float $countedCash, float $openingCash, ?string $notes, string $reason): void
    {
        [$counted, $opening] = $this->paise($countedCash, $openingCash);

        $this->change($closing, function (DailyCashClosing $row) use ($counted, $opening, $notes, $reason) {
            $before = $this->snapshot($row);
            $expected = (int) round((float) $row->expected_cash * 100) - (int) round((float) $row->opening_cash * 100) + $opening;
            $row->update($this->figures($expected, $counted, $opening, $notes) + ['reviewed_by' => null, 'reviewed_at' => null]);
            $this->record('billing.day_corrected', $row, ['reason' => $reason, 'before' => $before, 'after' => $this->snapshot($row)]);
        });
    }

    /**
     * Who did what to this closing, oldest first.
     *
     * @return list<array{event: string, by: ?string, at: ?string, reason: ?string, counted: ?float, difference: ?float}>
     */
    public function history(DailyCashClosing $closing): array
    {
        return SecurityAuditLog::query()->with('actor:id,name')->where('clinic_id', $closing->clinic_id)
            ->where('subject_type', class_basename($closing))->where('subject_id', $closing->id)->whereIn('event', array_keys(self::EVENTS))->orderBy('id')->get()
            ->map(fn (SecurityAuditLog $entry) => [
                'event' => self::EVENTS[$entry->event],
                'by' => $entry->actor?->name,
                'at' => $entry->occurred_at?->toIso8601String(),
                'reason' => $entry->context['reason'] ?? null,
                'counted' => $entry->context['after']['counted_cash'] ?? $entry->context['before']['counted_cash'] ?? null,
                'difference' => $entry->context['after']['difference'] ?? $entry->context['before']['difference'] ?? null,
            ])->values()->all();
    }

    /** One change to a closing that stands, with its row locked. */
    private function change(DailyCashClosing $closing, \Closure $change): void
    {
        DB::transaction(function () use ($closing, $change) {
            $row = DailyCashClosing::query()->withoutGlobalScopes()->whereKey($closing->id)->lockForUpdate()->firstOrFail();
            if ($row->reopened_at !== null) {
                throw new DomainException('This day was reopened. It has to be closed again first.');
            }
            $change($row);
        });
    }

    private function closingOn(Branch $branch, string $date): ?DailyCashClosing
    {
        return DailyCashClosing::query()->withoutGlobalScopes()->where('branch_id', $branch->id)->whereDate('business_date', $date)->with(['closer:id,name', 'reviewer:id,name'])->first();
    }

    /** @return array{0: int, 1: int} counted and opening cash, in paise */
    private function paise(float $countedCash, float $openingCash): array
    {
        $counted = (int) round($countedCash * 100);
        $opening = (int) round($openingCash * 100);
        if ($counted < 0 || $opening < 0) {
            throw new InvalidArgumentException('Cash cannot be negative.');
        }

        return [$counted, $opening];
    }

    /** @return array<string, mixed> the cash columns, in rupees, with the reason a difference needs */
    private function figures(int $expected, int $counted, int $opening, ?string $notes): array
    {
        $difference = $counted - $expected;
        $notes = trim((string) $notes);
        if ($difference !== 0 && $notes === '') {
            throw new InvalidArgumentException('Say why the cash counted does not match.');
        }

        return ['opening_cash' => $opening / 100, 'expected_cash' => $expected / 100, 'counted_cash' => $counted / 100, 'difference' => $difference / 100, 'notes' => $notes !== '' ? $notes : null];
    }

    /** @return array<string, mixed> */
    private function snapshot(DailyCashClosing $row): array
    {
        return [
            'opening_cash' => (float) $row->opening_cash, 'expected_cash' => (float) $row->expected_cash, 'counted_cash' => (float) $row->counted_cash,
            'difference' => (float) $row->difference, 'notes' => $row->notes, 'closed_by' => $row->closed_by,
        ];
    }

    /** @param  array<string, mixed>  $context */
    private function record(string $event, DailyCashClosing $row, array $context): void
    {
        $this->audit->record($event, $row, ['branch_id' => $row->branch_id, 'date' => $row->business_date->toDateString()] + $context, ['clinic_id' => $row->clinic_id, 'branch_id' => $row->branch_id]);
    }

    /** @return array<string, mixed> */
    private function present(DailyCashClosing $row): array
    {
        return [
            'id' => $row->id, 'date' => $row->business_date->toDateString(), 'opening_cash' => (float) $row->opening_cash, 'expected_cash' => (float) $row->expected_cash, 'counted_cash' => (float) $row->counted_cash,
            'difference' => (float) $row->difference, 'notes' => $row->notes, 'by' => $row->closer?->name, 'by_id' => $row->closed_by, 'closed_at' => $row->closed_at?->toIso8601String(),
            'status' => match (true) {
                $row->reopened_at !== null => 'reopened',
                $row->reviewed_at !== null => 'approved',
                default => 'closed',
            },
            'reviewed_by' => $row->reviewed_at !== null ? $row->reviewer?->name : null,
        ];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} the clinic's day as UTC bounds */
    private function window(string $date): array
    {
        $start = CarbonImmutable::parse($date, ClinicClock::timezone())->startOfDay();

        return [$start->setTimezone(config('app.timezone')), $start->addDay()->setTimezone(config('app.timezone'))];
    }
}
