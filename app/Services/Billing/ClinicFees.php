<?php

namespace App\Services\Billing;

use App\ClinicPermission;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\ClinicFeeVersion;
use App\Models\ClinicMembership;
use App\Models\ClinicSpecialty;
use App\Models\User;
use App\Services\Security\SecurityAudit;
use App\Support\Specialty\PracticeAreas;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only writer of `clinic_fee_versions` and the one place a visit fee is
 * looked up.
 *
 * Lookup order, most specific first: the doctor at the branch, the doctor,
 * the branch, the clinic. The first row in force wins, even when it is
 * disabled (not charged) or zero (free): an explicit zero never falls through
 * to a broader fee. No row anywhere means "not set".
 *
 * Setting a fee never edits a row: the open one is closed where the new one
 * starts. Only the owner, or a member with All-Branch Access who holds
 * `settings.manage` at every branch, may change a fee; a branch admin may
 * not, not even their own branch's.
 *
 * The rules are a per-clinic switch (`billing_config.fee_rules_enabled`),
 * off by default and available only to clinics that run Dental. While it is
 * off, a visit is priced exactly as before: by the doctor's own fee.
 */
class ClinicFees
{
    public const SWITCH = 'fee_rules_enabled';

    public const FOLLOW_UP_FREE_DAYS = 'follow_up_free_days';

    public function __construct(protected SecurityAudit $audit) {}

    public function rulesEnabled(Clinic $clinic): bool
    {
        return (bool) (($clinic->billing_config ?? [])[self::SWITCH] ?? false);
    }

    /** Whether the fee rules apply to a visit of this practice area: switched on, and Dental only. */
    public function appliesTo(Clinic $clinic, ?string $module): bool
    {
        return $this->rulesEnabled($clinic) && ($module === null || $module === 'dental');
    }

    /** The switch can be turned on only by a clinic that runs Dental. */
    public function runsDental(Clinic $clinic): bool
    {
        $areas = app(PracticeAreas::class);

        return ClinicSpecialty::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->pluck('specialty_key')->contains(fn ($key) => $areas->moduleOfSpecialty($key) === 'dental');
    }

    /** Days a follow-up stays free after the last paid consultation of the same case; null: no free window. */
    public function followUpFreeDays(Clinic $clinic): ?int
    {
        $days = ($clinic->billing_config ?? [])[self::FOLLOW_UP_FREE_DAYS] ?? null;

        return is_numeric($days) && (int) $days > 0 ? (int) $days : null;
    }

    public function resolve(int $clinicId, string $key, ?int $branchId, ?int $doctorId, ?CarbonInterface $at = null): ?ClinicFeeVersion
    {
        $at ??= now();
        $scopes = [[$branchId, $doctorId], [null, $doctorId], [$branchId, null], [null, null]];
        $seen = [];
        foreach ($scopes as [$branch, $doctor]) {
            if (isset($seen[$branch.'|'.$doctor])) {
                continue;
            }
            $seen[$branch.'|'.$doctor] = true;
            $row = ClinicFeeVersion::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)->where('fee_key', $key)
                ->where('branch_id', $branch)->where('doctor_id', $doctor)
                ->where('effective_from', '<=', $at)->where(fn ($open) => $open->whereNull('effective_to')->orWhere('effective_to', '>', $at))
                ->orderByDesc('effective_from')->orderByDesc('id')->first();
            if ($row !== null) {
                return $row;
            }
        }

        return null;
    }

    /**
     * The owner always; otherwise a member with All-Branch Access who holds `settings.manage` where the change
     * lands: at that branch for a branch's fee, at every branch for a clinic-wide one (as for expenses).
     */
    public function mayChange(User $by, Clinic $clinic, ?Branch $branch = null): bool
    {
        $membership = ClinicMembership::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('user_id', $by->id)->first();
        if ($membership === null) {
            return false;
        }
        if ($membership->is_primary_owner) {
            return true;
        }
        if (! $membership->has_all_branches_access) {
            return false;
        }
        if ($branch !== null) {
            return $branch->clinic_id === $clinic->id && $by->hasClinicPermissionAt(ClinicPermission::SettingsManage, $branch);
        }
        $branches = Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->get();

        return $branches->isNotEmpty() && $branches->every(fn (Branch $branch) => $by->hasClinicPermissionAt(ClinicPermission::SettingsManage, $branch));
    }

    /** @throws AuthorizationException */
    public function change(Clinic $clinic, User $by, string $key, ?Branch $branch, ?ClinicEmployee $doctor, float $amount, bool $enabled = true, ?CarbonInterface $from = null): ClinicFeeVersion
    {
        if (! $this->mayChange($by, $clinic, $branch)) {
            throw new AuthorizationException('Only the owner or an all-branch administrator can change fees.');
        }
        if (! in_array($key, ClinicFeeVersion::KEYS, true)) {
            throw new InvalidArgumentException('Unknown fee.');
        }
        if ($amount < 0) {
            throw new InvalidArgumentException('A fee cannot be negative.');
        }
        if ($branch !== null && $branch->clinic_id !== $clinic->id) {
            throw new InvalidArgumentException('Set a fee at one of this clinic\'s own branches.');
        }
        if ($doctor !== null && $doctor->clinic_id !== $clinic->id) {
            throw new InvalidArgumentException('Set a fee for one of this clinic\'s own doctors.');
        }
        $from ??= now();
        if ($from->lt(now()->startOfDay())) {
            throw new InvalidArgumentException('A fee cannot start in the past: what was charged then stays as it was.');
        }

        return DB::transaction(function () use ($clinic, $by, $key, $branch, $doctor, $amount, $enabled, $from) {
            $open = ClinicFeeVersion::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('fee_key', $key)
                ->where('branch_id', $branch?->id)->where('doctor_id', $doctor?->id)->whereNull('effective_to')
                ->lockForUpdate()->first();
            if ($open && (float) $open->amount === round($amount, 2) && $open->is_enabled === $enabled && $open->effective_from->lte($from)) {
                return $open;
            }
            $open?->update(['effective_to' => $from]);

            $row = ClinicFeeVersion::query()->withoutGlobalScopes()->create([
                'clinic_id' => $clinic->id, 'branch_id' => $branch?->id, 'doctor_id' => $doctor?->id, 'fee_key' => $key,
                'is_enabled' => $enabled, 'amount' => round($amount, 2), 'effective_from' => $from, 'created_by' => $by->id,
            ]);
            $this->audit->record('fee.changed', $row, [
                'fee_key' => $key, 'branch_id' => $branch?->id, 'doctor_id' => $doctor?->id,
                'from_amount' => $open?->amount, 'from_enabled' => $open?->is_enabled,
                'to_amount' => $row->amount, 'to_enabled' => $enabled, 'effective_from' => $from->toIso8601String(),
            ], ['clinic_id' => $clinic->id]);

            return $row;
        });
    }

    /**
     * Every version of the fees at one scope, newest first (bounded).
     *
     * @return Collection<int, ClinicFeeVersion>
     */
    public function history(int $clinicId, ?int $branchId = null, ?int $doctorId = null, int $limit = 200): Collection
    {
        return ClinicFeeVersion::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)
            ->where('branch_id', $branchId)->where('doctor_id', $doctorId)
            ->orderByDesc('effective_from')->orderByDesc('id')->limit($limit)->get();
    }
}
