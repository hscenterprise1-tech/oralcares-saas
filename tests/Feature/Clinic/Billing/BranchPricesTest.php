<?php

use App\ClinicRole;
use App\Models\Branch;
use App\Models\CatalogPriceVersion;
use App\Models\ClinicalProcedure;
use App\Models\ClinicMembership;
use App\Services\ClinicContext;
use App\Services\ClinicRoleAssignmentService;
use App\Services\ProcedureCatalogService;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\ReceptionFixture;

/*
 * Phase 1, Package 2: a service's price at one branch, and "Use clinic price".
 * Nothing is deleted: the branch's price is closed and history stays.
 */

beforeEach(function () {
    $this->f = ReceptionFixture::make();
    $this->clinic = $this->f->clinic;
    $this->other = Branch::factory()->create(['clinic_id' => $this->clinic->id]);
    $this->service = ClinicalProcedure::create(['clinic_id' => $this->clinic->id, 'code' => 'SCL', 'name' => 'Scaling', 'category' => 'Preventive', 'is_active' => true]);
    app(ProcedureCatalogService::class)->setClinicPricing($this->clinic, $this->service, 1000);
    $this->ownerSession = [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => ClinicMembership::withoutGlobalScopes()->where('user_id', $this->f->owner->id)->value('id'), ClinicContext::SESSION_BRANCH_ID => $this->f->branch->id];
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->ownerSession);
    $this->price = fn (?Branch $branch) => app(ProcedureCatalogService::class)->effectivePrice($this->clinic->id, $this->service, $branch?->id);
    $this->payload = fn (Branch $branch, array $extra = []) => ['branch_id' => $branch->id, 'procedure_id' => $this->service->id, ...$extra];
});

test('a branch can have its own price and go back to the clinic price, with history kept', function () {
    ($this->asOwner)()->put(route('admin.catalog.branch-prices.set'), ($this->payload)($this->other, ['amount' => 1400]))->assertSessionHasNoErrors();
    expect(($this->price)($this->other))->toBe(1400.0)->and(($this->price)($this->f->branch))->toBe(1000.0);

    ($this->asOwner)()->delete(route('admin.catalog.branch-prices.clear'), ($this->payload)($this->other))->assertSessionHasNoErrors();
    expect(($this->price)($this->other))->toBe(1000.0);
    expect(CatalogPriceVersion::withoutGlobalScopes()->where('branch_id', $this->other->id)->count())->toBe(1)
        ->and(CatalogPriceVersion::withoutGlobalScopes()->where('branch_id', $this->other->id)->first()->effective_to)->not->toBeNull();
    expect(DB::table('security_audit_logs')->where('event', 'catalog.price.cleared')->count())->toBe(1);

    // Clearing a branch that has no price of its own changes nothing.
    ($this->asOwner)()->delete(route('admin.catalog.branch-prices.clear'), ($this->payload)($this->other))->assertSessionHasNoErrors();
    expect(DB::table('security_audit_logs')->where('event', 'catalog.price.cleared')->count())->toBe(1);
});

test('the page lists the clinic price, the branch price and which branch it is for', function () {
    ($this->asOwner)()->put(route('admin.catalog.branch-prices.set'), ($this->payload)($this->other, ['amount' => 1400]));

    ($this->asOwner)()->get(route('admin.catalog.branch-prices.index', ['branch_id' => $this->other->id]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('ClinicPortal/Admin/BranchPrices')
        ->where('branch.id', $this->other->id)
        ->where('services.0.clinic_price', 1000)
        ->where('services.0.branch_price', 1400));
});

test('a branch-limited admin cannot use the branch price page', function () {
    [$admin, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    ClinicMembership::withoutGlobalScopes()->whereKey($session[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID])->update(['has_all_branches_access' => false]);
    app(ClinicRoleAssignmentService::class)->syncRoles($admin, [ClinicRole::ClinicAdmin->value], [$this->f->branch]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $as = fn () => $this->actingAs($admin->fresh())->withSession($session);

    $as()->put(route('admin.catalog.branch-prices.set'), ($this->payload)($this->other, ['amount' => 1]))->assertForbidden();
    $as()->delete(route('admin.catalog.branch-prices.clear'), ($this->payload)($this->other))->assertForbidden();
    expect(($this->price)($this->other))->toBe(1000.0);

    // The Admin pages are closed to a branch-limited admin altogether, so their own branch is refused here too:
    // their existing own-branch service price rights (`CatalogPricing::assertMayPriceAt`) are untouched.
    $as()->put(route('admin.catalog.branch-prices.set'), ($this->payload)($this->f->branch, ['amount' => 900]))->assertForbidden();
    expect(($this->price)($this->f->branch))->toBe(1000.0);
});
