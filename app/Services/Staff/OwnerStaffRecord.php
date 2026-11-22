<?php

namespace App\Services\Staff;

use App\ClinicMembershipStatus;
use App\EmploymentStatus;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\ClinicMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The clinic owner's own staff record.
 *
 * Provisioning makes the owner a login with a membership, not a staff member. Billing, payments and the other desk
 * writers record who did the work by staff record, so an owner who also runs the desk (the usual case in a small
 * clinic) could see the checkout but not raise a bill. This gives the primary owner a plain, non-clinical staff record
 * (an administrator, active, placed at the main branch), once, when they finish their account or first need one.
 * It never makes the owner a doctor: that stays a choice made under Staff.
 */
class OwnerStaffRecord
{
    /** The owner's staff record, made if it is missing; null for anyone who is not the clinic's primary owner. */
    public function ensureFor(Clinic $clinic, User $user): ?ClinicEmployee
    {
        $existing = ClinicEmployee::withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('user_id', $user->id)->first();
        if ($existing) {
            return $existing;
        }

        $isPrimaryOwner = ClinicMembership::withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)->where('user_id', $user->id)
            ->where('is_primary_owner', true)->where('status', ClinicMembershipStatus::Active)->exists();
        if (! $isPrimaryOwner) {
            return null;
        }

        return DB::transaction(function () use ($clinic, $user) {
            $main = Branch::withoutGlobalScopes()->where('clinic_id', $clinic->id)->orderByDesc('is_main')->orderBy('id')->first();

            $employee = ClinicEmployee::withoutGlobalScopes()->create([
                'clinic_id' => $clinic->id,
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'status' => EmploymentStatus::Active,
                'staff_type' => 'admin',
                'primary_branch_id' => $main?->id,
                'joining_date' => now()->toDateString(),
                'status_changed_at' => now(),
            ]);
            if ($main) {
                $employee->branches()->attach($main->id, ['is_active' => true]);
            }

            return $employee;
        });
    }
}
