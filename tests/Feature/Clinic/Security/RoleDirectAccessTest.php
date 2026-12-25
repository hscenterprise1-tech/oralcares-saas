<?php

use App\ClinicMembershipStatus;
use App\ClinicRole;
use App\Models\ClinicEmployee;
use App\Models\ClinicMembership;
use App\Models\User;
use App\Services\ClinicContext;
use App\Services\Staff\ClinicCustomAccess;
use App\UserType;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/**
 * What each job can open by typing the address, whatever its menu shows.
 * A page added to `SENSITIVE_PAGES` is closed to every role not listed for it.
 */
const SENSITIVE_PAGES = [
    'admin/access', 'admin/roles', 'subscription', 'activity', 'admin/employees', 'admin/settings',
    'billing', 'billing/summary', 'expenses', 'payroll', 'reports', 'consultations',
    'reception/day-closing', 'patients/create', 'messages', 'queue',
];

beforeEach(function () {
    $this->f = ReceptionFixture::make();
    /** @return array{0: User, 1: array<string, int>} */
    $this->member = function (string $job): array {
        $standard = ['administrator' => ClinicRole::ClinicAdmin, 'dentist' => ClinicRole::Doctor, 'receptionist' => ClinicRole::Receptionist, 'billing staff' => ClinicRole::BillingStaff];
        if (isset($standard[$job])) {
            $member = $this->f->memberWithRole($standard[$job]);
            // Every staff login has a staff record; a dentist's is a practitioner's.
            $job === 'dentist'
                ? $this->f->doctor('Dr. Access', $member[0])
                : ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $member[0]->id, 'name' => $job, 'email' => $member[0]->email, 'status' => 'active']);

            return $member;
        }

        $user = User::factory()->create(['user_type' => UserType::ClinicUser]);
        $membership = ClinicMembership::factory()->create([
            'clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'is_primary_owner' => false,
            'has_all_branches_access' => true, 'status' => ClinicMembershipStatus::Active,
        ]);
        ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'name' => $job, 'email' => $user->email, 'status' => 'active']);
        $access = app(ClinicCustomAccess::class);
        $access->assign($membership, [$access->create($this->f->clinic, $job, $job, $this->f->owner)->id], $this->f->owner);

        return [$user, [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $this->f->branch->id]];
    };
});

test('a role opens its own pages by address and no other sensitive page', function (string $job, array $allowed) {
    [$user, $session] = ($this->member)($job);

    $opened = collect(SENSITIVE_PAGES)->mapWithKeys(function (string $page) use ($user, $session) {
        app()->forgetScopedInstances();
        $status = $this->actingAs($user)->withSession($session)->get("/clinic/{$page}")->getStatusCode();
        expect($status)->toBeIn([200, 403], "/clinic/{$page}");

        return [$page => $status === 200];
    });

    expect($opened->filter()->keys()->all())->toEqualCanonicalizing($allowed);
})->with([
    // No money page until the owner gives the permission for it.
    'administrator' => ['administrator', ['admin/employees', 'admin/settings', 'reports', 'consultations', 'patients/create', 'messages', 'queue']],
    'dentist' => ['dentist', ['reports', 'consultations']],
    'receptionist' => ['receptionist', ['billing', 'reception/day-closing', 'patients/create', 'messages', 'queue']],
    'billing staff' => ['billing staff', ['billing', 'reports']],
    'nurse' => ['Nurse', ['consultations']],
    'dental assistant' => ['Dental Assistant', ['consultations']],
    'lab technician' => ['Lab / Technician', ['consultations']],
    // The accountant reads the closings (never closes or reviews them: `DayClosingPermissionsTest`).
    'accountant' => ['Accountant', ['billing', 'billing/summary', 'expenses', 'payroll', 'reports', 'reception/day-closing']],
    'manager' => ['Manager', ['admin/employees', 'billing', 'billing/summary', 'reports', 'patients/create', 'messages', 'queue']],
]);

test('every page a role\'s menu offers opens for that role', function (string $job) {
    [$user, $session] = ($this->member)($job);
    $as = function () use ($user, $session) {
        app()->forgetScopedInstances();

        return $this->actingAs($user)->withSession($session);
    };

    $menu = [];
    $as()->get('/clinic/notifications')->assertOk()->assertInertia(function (Assert $page) use (&$menu) {
        $menu = collect($page->toArray()['props']['clinic']['navigation'])->pluck('href', 'key')->filter()->all();
    });

    expect($menu)->not->toBeEmpty();
    foreach ($menu as $key => $href) {
        expect($as()->get($href)->getStatusCode())->toBeIn([200, 302], "{$job}: menu entry {$key} ({$href})");
    }
})->with(['administrator', 'dentist', 'receptionist', 'billing staff', 'Nurse', 'Dental Assistant', 'Lab / Technician', 'Accountant', 'Manager']);
