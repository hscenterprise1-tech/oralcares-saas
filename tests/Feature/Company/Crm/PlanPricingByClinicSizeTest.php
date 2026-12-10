<?php

use App\Models\CompanyEmployee;
use App\Models\CompanyPackageAddon;
use App\Models\CompanyPlan;
use App\Models\Lead;
use App\Models\LeadBranch;
use App\Models\Organization;
use App\Models\Trial;
use App\Models\User;
use App\Services\CRM\PlanPricingService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seller = Organization::factory()->provider()->create(['state' => 'Maharashtra']);
    $this->rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->seller->id,
    ]), ['view-crm', 'view-quotations', 'view-leads', 'edit own leads', 'create leads', 'manage-quotations']);
    CompanyEmployee::create(['organization_id' => $this->seller->id, 'user_id' => $this->rep->id, 'employee_code' => 'EMP-PR1', 'employment_status' => 'active']);

    $this->lead = Lead::factory()->create(['organization_id' => $this->seller->id, 'assigned_user_id' => $this->rep->id, 'state' => 'Maharashtra', 'branch_count' => 1]);

    $this->small = CompanyPlan::factory()->create(['name' => 'Small', 'price' => 2500, 'max_doctors' => 2, 'max_branches' => 1, 'is_active' => true]);
    $this->large = CompanyPlan::factory()->create(['name' => 'Large', 'price' => 6000, 'max_doctors' => 10, 'max_branches' => 3, 'is_active' => true]);

    /* The only places a price can come from: the packages above and these catalogue add-ons. */
    $this->doctorAddon = CompanyPackageAddon::create(['name' => 'Extra doctor logins', 'entitlement' => 'additional_doctors', 'price' => 800, 'pricing_basis' => 'flat', 'is_active' => true]);
    $this->branchAddon = CompanyPackageAddon::create(['name' => 'Extra branches', 'entitlement' => 'extra_branch', 'price' => 1500, 'pricing_basis' => 'flat', 'is_active' => true]);
});

it('charges only the package price when the clinic fits inside it', function () {
    $priced = app(PlanPricingService::class)->price($this->small, 2, 1);

    expect($priced['total'])->toBe(2500.0)->and($priced['lines'])->toBe([])->and($priced['can_price'])->toBeTrue();
});

it('adds each doctor and branch beyond the package from the add-on catalogue', function () {
    $priced = app(PlanPricingService::class)->price($this->small, 5, 3);

    /* 2500 + 3 extra doctors × 800 + 2 extra branches × 1500 */
    expect($priced['total'])->toBe(7900.0)
        ->and($priced['extra_doctors'])->toBe(3)
        ->and($priced['extra_branches'])->toBe(2)
        ->and(collect($priced['lines'])->pluck('company_package_addon_id')->all())->toBe([$this->doctorAddon->id, $this->branchAddon->id])
        ->and(collect($priced['lines'])->pluck('item_type')->unique()->all())->toBe(['addon']);
});

it('cannot price extra doctors when the catalogue has no add-on for them, and says what to set up', function () {
    $this->doctorAddon->delete();

    $priced = app(PlanPricingService::class)->price($this->small, 4, 1);

    expect($priced['can_price'])->toBeFalse()->and($priced['problems'][0])->toContain('Extra doctor logins');
});

it('ignores an add-on that has been switched off', function () {
    $this->doctorAddon->update(['is_active' => false]);

    expect(app(PlanPricingService::class)->price($this->small, 4, 1)['can_price'])->toBeFalse();
});

it('puts the cheapest package that can serve the clinic first and marks it recommended', function () {
    $options = app(PlanPricingService::class)->options(CompanyPlan::where('is_active', true)->get(), 6, 1);

    /* Small: 2500 + 4 × 800 = 5700. Large: 6000. */
    expect(collect($options)->pluck('name')->all())->toBe(['Small', 'Large'])
        ->and($options[0]['recommended'])->toBeTrue()
        ->and($options[0]['total'])->toBe(5700.0);
});

it('marks a package as unable to serve the clinic when the add-on it would need is missing', function () {
    $this->doctorAddon->delete();

    $options = collect(app(PlanPricingService::class)->options(CompanyPlan::where('is_active', true)->get(), 6, 1));

    /* Small needs four extra doctors and has no add-on to sell them; Large includes ten. */
    expect($options->firstWhere('name', 'Large')['recommended'])->toBeTrue()
        ->and($options->firstWhere('name', 'Small')['can_price'])->toBeFalse();
});

it('reads the doctors and branches recorded on the deal, and says so when doctors were never recorded', function () {
    expect(app(PlanPricingService::class)->facilityCounts($this->lead))->toBe(['doctors' => null, 'branches' => 1]);

    LeadBranch::create(['lead_id' => $this->lead->id, 'name' => 'HQ', 'is_main' => true, 'doctor_count' => 3]);
    LeadBranch::create(['lead_id' => $this->lead->id, 'name' => 'North', 'is_main' => false, 'doctor_count' => 2]);

    expect(app(PlanPricingService::class)->facilityCounts($this->lead->fresh()))->toBe(['doctors' => 5, 'branches' => 2]);
});

it('offers every package priced for the deal through the plan options endpoint', function () {
    LeadBranch::create(['lead_id' => $this->lead->id, 'name' => 'HQ', 'is_main' => true, 'doctor_count' => 6]);

    $this->actingAs($this->rep)->getJson(route('company.crm.quotations.plan-options', $this->lead))
        ->assertOk()
        ->assertJsonPath('recorded_doctors', 6)
        ->assertJsonPath('options.0.name', 'Small')
        ->assertJsonPath('options.0.recommended', true)
        ->assertJsonPath('options.0.total', 5700);
});

it('names the package the clinic trialled, so the quotation can start on it', function () {
    $url = route('company.crm.quotations.plan-options', $this->lead);

    $this->actingAs($this->rep)->getJson($url)->assertOk()->assertJsonPath('trial_plan_id', null);

    Trial::factory()->create(['lead_id' => $this->lead->id, 'company_plan_id' => $this->small->id]);
    Trial::factory()->create(['lead_id' => $this->lead->id, 'company_plan_id' => $this->large->id]);

    /* The latest trial is the one that counts. */
    $this->actingAs($this->rep)->getJson($url)->assertOk()->assertJsonPath('trial_plan_id', $this->large->id);
});

it('lets a rep try another clinic size without changing the deal', function () {
    $this->actingAs($this->rep)->getJson(route('company.crm.quotations.plan-options', [$this->lead, 'doctors' => 12, 'branches' => 1]))
        ->assertOk()->assertJsonPath('doctors', 12)->assertJsonPath('options.0.name', 'Large');
});

it('builds the quotation with the catalogue add-on as a line and prices the total to match', function () {
    $this->actingAs($this->rep)->post(route('company.crm.quotations.store'), [
        'lead_id' => $this->lead->id, 'company_plan_id' => $this->small->id, 'doctors' => 5, 'branches' => 1, 'billing_cycle' => 'monthly',
    ])->assertSessionHasNoErrors();

    $quotation = $this->lead->quotations()->with('items')->latest('id')->firstOrFail();
    $extra = $quotation->items->firstWhere('company_package_addon_id', $this->doctorAddon->id);

    expect($extra)->not->toBeNull()->and((int) $extra->quantity)->toBe(3)->and((float) $extra->unit_price)->toBe(800.0)
        ->and((float) $quotation->subtotal)->toBe(4900.0);
});

it('sells three months unless told otherwise, with GST already inside the price', function () {
    $this->small->update(['price' => 1500]);

    $this->actingAs($this->rep)->post(route('company.crm.quotations.store'), [
        'lead_id' => $this->lead->id, 'company_plan_id' => $this->small->id, 'doctors' => 2, 'branches' => 1,
    ])->assertSessionHasNoErrors();

    $quotation = $this->lead->quotations()->latest('id')->firstOrFail();

    /* ₹1,500 a month × 3, paid at once. The 18% is part of the ₹4,500, not on top of it. */
    expect($quotation->billing_cycle->value)->toBe('quarterly')
        ->and($quotation->prices_include_gst)->toBeTrue()
        ->and((float) $quotation->grand_total)->toBe(4500.0)
        ->and((float) $quotation->taxable_amount)->toBe(3813.56)
        ->and((float) $quotation->tax)->toBe(686.44);
});

it('charges monthly add-ons for every month of the term and a one-time one only once', function () {
    $monthly = CompanyPackageAddon::create(['name' => 'Online booking', 'entitlement' => 'module:booking', 'price' => 500, 'pricing_basis' => 'per_month', 'is_active' => true]);
    $once = CompanyPackageAddon::create(['name' => 'Onboarding visit', 'price' => 3000, 'pricing_basis' => 'flat', 'is_active' => true]);

    $this->actingAs($this->rep)->post(route('company.crm.quotations.store'), [
        'lead_id' => $this->lead->id, 'company_plan_id' => $this->small->id, 'doctors' => 2, 'branches' => 1,
        'billing_cycle' => 'annual', 'addon_ids' => [$monthly->id, $once->id],
    ])->assertSessionHasNoErrors();

    /* 2500 × 12 + 500 × 12 + 3000 once. */
    expect((float) $this->lead->quotations()->latest('id')->firstOrFail()->grand_total)->toBe(39000.0);
});

it('refuses to quote a package that cannot cover the clinic and says why', function () {
    $this->doctorAddon->delete();

    $this->actingAs($this->rep)->post(route('company.crm.quotations.store'), [
        'lead_id' => $this->lead->id, 'company_plan_id' => $this->small->id, 'doctors' => 4, 'branches' => 1,
    ])->assertSessionHasErrors('items');

    expect($this->lead->quotations()->count())->toBe(0);
});

it('does not offer the extra-doctor and extra-branch add-ons for ticking, so they are never charged twice', function () {
    $other = CompanyPackageAddon::create(['name' => 'Online booking', 'entitlement' => 'module:booking', 'price' => 500, 'pricing_basis' => 'flat', 'is_active' => true]);
    $plain = CompanyPackageAddon::create(['name' => 'Onboarding visit', 'price' => 3000, 'pricing_basis' => 'flat', 'is_active' => true]);

    $this->actingAs($this->rep)->get(route('company.crm.quotations.index'))->assertInertia(fn ($page) => $page
        ->where('addons', fn ($addons) => collect($addons)->pluck('name')->sort()->values()->all() === ['Onboarding visit', 'Online booking']));
});

it('keeps another organisation from reading the plan options of this deal', function () {
    $other = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => Organization::factory()->provider()->create()->id,
    ]), ['view-crm', 'view-leads', 'edit own leads']);

    $this->actingAs($other)->getJson(route('company.crm.quotations.plan-options', $this->lead))->assertForbidden();
});
