<?php

namespace App\Services\Billing;

use App\BillingStatus;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\PatientBilling;
use App\Models\User;
use App\PaymentMethod;
use App\Services\OwnerMode\OwnerMode;
use App\Services\Security\SecurityAudit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Where a bill's money goes: the UPI ID and the payment methods, per clinic
 * with an optional branch override.
 *
 * A bill keeps the UPI ID in force when it was made (`upi_snapshot`), and its
 * payment link and printed QR pay into that, never into whatever the UPI ID
 * is today: changing a UPI ID does not redirect an unpaid bill. Moving old
 * unpaid bills to a new UPI ID is a separate, explicit, logged choice.
 *
 * Only the owner or an all-branch administrator (`ClinicFees::mayChange`)
 * changes either, after confirming their password, and the audit entry holds
 * masked IDs. Before the change, `impact()` says how many unpaid bills and
 * links it touches.
 */
class BranchPayments
{
    public function __construct(
        protected SecurityAudit $audit,
        protected OwnerMode $ownerMode,
        protected ClinicFees $fees,
    ) {}

    /** The UPI ID a new bill at this branch pays into: the branch's own, else the clinic's. */
    public function effectiveUpi(Clinic $clinic, ?Branch $branch): ?string
    {
        return $this->clean($branch?->getAttribute('upi_id')) ?? $this->clean(($clinic->billing_config ?? [])['upi_id'] ?? null);
    }

    /** What a bill's link and QR pay into: its snapshot; an older bill with none follows its branch's current ID. */
    public function upiForBill(PatientBilling $bill, Clinic $clinic): ?string
    {
        $snapshot = $this->clean($bill->getAttribute('upi_snapshot'));
        if ($snapshot !== null) {
            return $snapshot;
        }
        $branch = $bill->branch_id ? Branch::query()->withoutGlobalScopes()->find($bill->branch_id) : null;

        return $this->effectiveUpi($clinic, $branch);
    }

    /** The column that holds the snapshot exists (it arrives with its migration). */
    public function snapshotsRecorded(): bool
    {
        static $has = null;

        return $has ??= Schema::hasColumn('patient_billings', 'upi_snapshot');
    }

    /**
     * The payment methods accepted at a branch: its own list when it has one, else the clinic's.
     *
     * @return list<string>
     */
    public function methodKeys(Clinic $clinic, ?int $branchId): array
    {
        $own = $branchId ? (array) (Branch::query()->withoutGlobalScopes()->find($branchId)?->getAttribute('payment_methods') ?? []) : [];

        return array_values($own !== [] ? $own : (array) (($clinic->billing_config ?? [])['payment_methods'] ?? []));
    }

    /**
     * Unpaid bills a UPI change at this scope would touch: those still paying into the ID now in force there.
     *
     * @return array{bills: int, amount: float, current: ?string}
     */
    public function impact(Clinic $clinic, ?Branch $branch): array
    {
        $current = $this->effectiveUpi($clinic, $branch);
        $query = $this->openBills($clinic, $branch, $current);

        return ['bills' => (clone $query)->count(), 'amount' => round((float) (clone $query)->sum('outstanding_balance'), 2), 'current' => $current === null ? null : $this->mask($current)];
    }

    /**
     * @return array{changed: bool, migrated: int}
     *
     * @throws AuthorizationException
     */
    public function changeUpi(Clinic $clinic, ?Branch $branch, User $by, ?string $new, bool $migrateOpen = false): array
    {
        $this->assertMay($clinic, $by, 'billing.upi_change', ['branch_id' => $branch?->id], $branch);
        $new = $this->clean($new);
        $old = $branch ? $this->clean($branch->getAttribute('upi_id')) : $this->clean(($clinic->billing_config ?? [])['upi_id'] ?? null);
        if ($new === $old) {
            return ['changed' => false, 'migrated' => 0];
        }
        $impact = $this->impact($clinic, $branch);

        return DB::transaction(function () use ($clinic, $branch, $new, $old, $migrateOpen, $impact) {
            $previousEffective = $this->effectiveUpi($clinic, $branch);
            if ($branch) {
                $branch->forceFill(['upi_id' => $new])->save();
            } else {
                $clinic->update(['billing_config' => [...(array) ($clinic->billing_config ?? []), 'upi_id' => $new]]);
            }
            $migrated = 0;
            if ($migrateOpen && $this->snapshotsRecorded()) {
                $target = $this->effectiveUpi($clinic, $branch);
                $migrated = $this->openBills($clinic, $branch, $previousEffective)->update(['upi_snapshot' => $target]);
                $this->audit->record('payments.upi_links_migrated', $branch ?? $clinic, [
                    'branch_id' => $branch?->id, 'bills' => $migrated, 'from' => $this->mask($previousEffective), 'to' => $this->mask($target),
                ], ['clinic_id' => $clinic->id]);
            }
            $this->audit->record('payments.upi_changed', $branch ?? $clinic, [
                'branch_id' => $branch?->id, 'from' => $this->mask($old), 'to' => $this->mask($new),
                'unpaid_bills_affected_count' => $impact['bills'], 'old_links_migrated' => $migrated,
            ], ['clinic_id' => $clinic->id]);

            return ['changed' => true, 'migrated' => $migrated];
        });
    }

    /**
     * A branch's own list of payment methods; empty or null goes back to the clinic's.
     *
     * @param  list<string>|null  $methods
     *
     * @throws AuthorizationException
     */
    public function changeMethods(Clinic $clinic, Branch $branch, User $by, ?array $methods): void
    {
        $this->assertMay($clinic, $by, 'billing.methods_change', ['branch_id' => $branch->id], $branch);
        $methods = array_values(array_unique(array_filter((array) $methods)));
        $known = array_map(fn (PaymentMethod $method) => $method->value, PaymentMethod::cases());
        if (array_diff($methods, $known) !== []) {
            throw new InvalidArgumentException('Choose from the payment methods the system knows.');
        }
        $before = (array) ($branch->getAttribute('payment_methods') ?? []);
        if ($before === $methods) {
            return;
        }
        $branch->forceFill(['payment_methods' => $methods === [] ? null : $methods])->save();
        $this->audit->record('payments.methods_changed', $branch, ['branch_id' => $branch->id, 'from' => $before, 'to' => $methods], ['clinic_id' => $clinic->id]);
    }

    /** @throws AuthorizationException */
    private function assertMay(Clinic $clinic, User $by, string $action, array $subject, ?Branch $branch = null): void
    {
        if (! $this->fees->mayChange($by, $clinic, $branch)) {
            throw new AuthorizationException('Only the owner or an all-branch administrator can change where patients pay.');
        }
        $this->ownerMode->requireForSensitiveAction($by, $action, OwnerMode::FRESH, $subject);
    }

    /** Unpaid bills at the scope whose snapshot is the given ID (or not recorded yet). */
    private function openBills(Clinic $clinic, ?Branch $branch, ?string $upi)
    {
        $query = PatientBilling::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->whereIn('status', [BillingStatus::Pending->value, BillingStatus::PartiallyPaid->value])->where('outstanding_balance', '>', 0)
            ->when($branch, fn ($q) => $q->where('branch_id', $branch->id), function ($q) use ($clinic) {
                // A clinic-wide change leaves a branch's own UPI ID alone.
                $own = Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->whereNotNull('upi_id')->where('upi_id', '!=', '')->pluck('id');
                $q->whereNotIn('branch_id', $own);
            });
        if ($this->snapshotsRecorded()) {
            $query->where(fn ($q) => $q->whereNull('upi_snapshot')->orWhere('upi_snapshot', $upi));
        }

        return $query;
    }

    private function clean(mixed $upi): ?string
    {
        $upi = is_string($upi) ? trim($upi) : null;

        return $upi === '' ? null : $upi;
    }

    /** `ash***@okaxis`: enough to recognise, not enough to pay. */
    public function mask(?string $upi): ?string
    {
        if ($upi === null) {
            return null;
        }
        [$name, $bank] = array_pad(explode('@', $upi, 2), 2, '');

        return mb_substr($name, 0, 2).'***'.($bank !== '' ? '@'.$bank : '');
    }
}
