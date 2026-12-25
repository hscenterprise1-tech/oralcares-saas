<?php

use App\ClinicRole;
use App\Models\Branch;
use App\Models\ClinicMembership;
use App\Services\ClinicRoleAssignmentService;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\ReceptionFixture;

/*
 * Phase 1 close-out: the six roles against every new money page and write,
 * through HTTP (browser and direct request are the same path). Only the owner and an
 * All-Branch Clinic Admin may reach fees, branch prices and where patients pay;
 * everyone else is refused on the server, not just hidden.
 */

beforeEach(function () {
    $this->f = ReceptionFixture::make();
    $this->east = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'East']);
    $make = function (ClinicRole $role, bool $allBranches) {
        [$user, $session] = $this->f->memberWithRole($role);
        if ($allBranches) {
            app(ClinicRoleAssignmentService::class)->syncRoles($user, [$role->value], [$this->f->branch, $this->east]);
        } else {
            ClinicMembership::withoutGlobalScopes()->whereKey($session['clinic_membership_id'] ?? array_values($session)[0])->update(['has_all_branches_access' => false]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return [$user->fresh(), $session];
    };
    $this->who = [
        'owner' => [$this->f->owner, withOwnerMode($this->f->session)],
        'all-branch admin' => (function () use ($make) {
            [$u, $s] = $make(ClinicRole::ClinicAdmin, true);

            return [$u, withAdminConfirmed($s)];
        })(),
        'branch admin' => (function () use ($make) {
            [$u, $s] = $make(ClinicRole::ClinicAdmin, false);

            return [$u, withAdminConfirmed($s)];
        })(),
        'doctor' => $make(ClinicRole::Doctor, false),
        'receptionist' => $make(ClinicRole::Receptionist, false),
        'billing staff' => $make(ClinicRole::BillingStaff, false),
    ];
    $this->as = fn (string $who) => $this->actingAs($this->who[$who][0])->withSession($this->who[$who][1]);
});

test('only owner and all-branch admin open the fee, branch price and branch payment pages', function (string $who, bool $allowed) {
    foreach (['admin.settings.fees', 'admin.settings.branch-payments', 'admin.catalog.branch-prices.index'] as $name) {
        $response = ($this->as)($who)->get(route($name));
        $allowed ? $response->assertOk() : $response->assertForbidden();
    }
})->with([['owner', true], ['all-branch admin', true], ['branch admin', false], ['doctor', false], ['receptionist', false], ['billing staff', false]]);

test('only owner and all-branch admin change fees, branch UPI and branch prices', function (string $who, bool $allowed) {
    $fee = ($this->as)($who)->post(route('admin.settings.fees.store'), ['fee_key' => 'consultation_new', 'amount' => 400, 'enabled' => true]);
    $upi = ($this->as)($who)->put(route('admin.settings.branch-payments.update'), ['branch_id' => $this->east->id, 'upi_id' => 'east@okaxis']);
    $rules = ($this->as)($who)->put(route('admin.settings.fees.rules'), ['fee_rules_enabled' => true]);

    foreach ([$fee, $upi, $rules] as $response) {
        $allowed ? expect($response->status())->not->toBe(403) : $response->assertForbidden();
    }
    expect($this->east->fresh()->upi_id)->toBe($allowed ? 'east@okaxis' : null);
})->with([['owner', true], ['all-branch admin', true], ['branch admin', false], ['doctor', false], ['receptionist', false], ['billing staff', false]]);

test('the owner is asked for the password again when it is stale', function () {
    $this->actingAs($this->f->owner)->withSession($this->f->session)
        ->put(route('admin.settings.branch-payments.update'), ['branch_id' => $this->east->id, 'upi_id' => 'east@okaxis'])->assertForbidden();
    expect($this->east->fresh()->upi_id)->toBeNull();
});
