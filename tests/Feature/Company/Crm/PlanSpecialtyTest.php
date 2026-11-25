<?php

use App\Models\CompanyEmployee;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use App\Services\CRM\UpsellEstimator;
use App\Support\Specialty\PlanSpecialty;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A package sells one specialty's product, and a deal may only be sold the
 * product of the specialty it practises — or a general package.
 */
beforeEach(function () {
    $this->seller = Organization::factory()->provider()->create(['state' => 'Maharashtra']);
    $this->rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->seller->id,
    ]), ['view-crm', 'view-quotations', 'view-leads', 'edit own leads', 'create leads', 'manage-quotations', 'view-trials']);
    CompanyEmployee::create(['organization_id' => $this->seller->id, 'user_id' => $this->rep->id, 'employee_code' => 'EMP-PS1', 'employment_status' => 'active']);

    $this->plan = function (string $name, array $modules = []): CompanyPlan {
        /* Not the factory: its names and keys come from a pool of four, and this builds more than that. */
        $plan = CompanyPlan::create([
            'name' => $name,
            'key' => str($name)->slug().'-'.uniqid(),
            'version' => 1,
            'price' => 3000,
            'billing_period' => 'monthly',
            'max_users' => 5,
            'max_doctors' => 5,
            'max_branches' => 2,
            'storage_limit_gb' => 10,
            'is_active' => true,
        ]);
        $plan->features()->sync(collect(['appointments', 'patients', ...$modules])
            ->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id));

        return $plan->fresh();
    };

    $this->dentalPlan = ($this->plan)('Dental Standard', ['dental']);
    $this->physioPlan = ($this->plan)('Physio Standard', ['physiotherapy']);
    $this->generalPlan = ($this->plan)('Growth');

    $this->leadOf = fn (array $specialties): Lead => Lead::factory()->create([
        'organization_id' => $this->seller->id,
        'assigned_user_id' => $this->rep->id,
        'state' => 'Maharashtra',
        'healthcare_specialties' => $specialties,
    ]);
});

it('says which specialty a package sells from its features', function () {
    $fit = app(PlanSpecialty::class);

    expect($fit->modulesOfPlan($this->dentalPlan))->toBe(['dental'])
        ->and($fit->label($this->dentalPlan))->toBe('Dental')
        ->and($fit->modulesOfPlan($this->physioPlan))->toBe(['physiotherapy'])
        ->and($fit->modulesOfPlan($this->generalPlan))->toBe([])
        ->and($fit->label($this->generalPlan))->toBeNull();
});

it('sells a Dental deal Dental and general packages and never the Physio one', function () {
    $fit = app(PlanSpecialty::class);
    $dental = ($this->leadOf)(['dental']);

    expect($fit->fitsLead($this->dentalPlan, $dental))->toBeTrue()
        ->and($fit->fitsLead($this->generalPlan, $dental))->toBeTrue()
        ->and($fit->fitsLead($this->physioPlan, $dental))->toBeFalse();
});

it('sells a Physio deal the Physio package and never the Dental one', function () {
    $fit = app(PlanSpecialty::class);
    $physio = ($this->leadOf)(['physiotherapy']);

    expect($fit->fitsLead($this->physioPlan, $physio))->toBeTrue()
        ->and($fit->fitsLead($this->dentalPlan, $physio))->toBeFalse();
});

it('does not narrow a deal that practises both, is multi-specialty, or has no specialty recorded', function () {
    $fit = app(PlanSpecialty::class);

    foreach ([['dental', 'physiotherapy'], ['multi_specialty'], []] as $specialties) {
        $lead = ($this->leadOf)($specialties);

        expect($fit->fitsLead($this->dentalPlan, $lead))->toBeTrue('dental plan for ['.implode(',', $specialties).']')
            ->and($fit->fitsLead($this->physioPlan, $lead))->toBeTrue('physio plan for ['.implode(',', $specialties).']');
    }
});

it('offers a deal only the packages it may be sold', function () {
    $dental = ($this->leadOf)(['dental']);

    $names = collect($this->actingAs($this->rep)
        ->getJson(route('company.crm.quotations.plan-options', $dental))
        ->assertOk()
        ->json('options'))->pluck('name')->all();

    expect($names)->toContain('Dental Standard', 'Growth')->not->toContain('Physio Standard');
});

it('refuses a quotation for a package of another specialty even when the request names it', function () {
    $dental = ($this->leadOf)(['dental']);

    $this->actingAs($this->rep)->post(route('company.crm.quotations.store'), [
        'lead_id' => $dental->id,
        'company_plan_id' => $this->physioPlan->id,
        'items' => [['title' => 'Physio Standard', 'quantity' => 1, 'unit_price' => 3000]],
    ])->assertSessionHasErrors('company_plan_id');

    $this->assertDatabaseMissing('company_quotations', ['lead_id' => $dental->id]);
});

it('accepts a quotation for the deal\'s own specialty package', function () {
    $dental = ($this->leadOf)(['dental']);

    $this->actingAs($this->rep)->post(route('company.crm.quotations.store'), [
        'lead_id' => $dental->id,
        'company_plan_id' => $this->dentalPlan->id,
        'items' => [['title' => 'Dental Standard', 'quantity' => 1, 'unit_price' => 3000]],
    ])->assertSessionHasNoErrors();
});

it('lets a deal change its package only to one that fits its specialties', function () {
    $dental = ($this->leadOf)(['dental']);

    $this->actingAs($this->rep)
        ->put(route('company.crm.leads.update', $dental), ['selected_plan_id' => $this->physioPlan->id])
        ->assertSessionHasErrors('selected_plan_id');

    expect($dental->fresh()->selected_plan_id)->not->toBe($this->physioPlan->id);
});

it('refuses a plan change that moves an account onto another specialty', function () {
    $fit = app(PlanSpecialty::class);

    expect($fit->fitsPlan($this->physioPlan, $this->dentalPlan))->toBeFalse()
        ->and($fit->fitsPlan($this->dentalPlan, $this->generalPlan))->toBeTrue()
        ->and($fit->fitsPlan($this->generalPlan, $this->dentalPlan))->toBeTrue()
        ->and($fit->fitsPlan($this->dentalPlan, $this->dentalPlan))->toBeTrue()
        ->and($fit->fitsPlan($this->physioPlan, null))->toBeTrue();
});

it('refuses to start a trial on a package of another specialty', function () {
    $dental = ($this->leadOf)(['dental']);
    $dental->update(['address_line1' => '12 MG Road', 'city' => 'Pune', 'state' => 'Maharashtra', 'postal_code' => '411001']);

    grantCrmPermissions($this->rep, ['trials.provision']);

    $this->actingAs($this->rep->fresh())->post(route('company.crm.trials.store'), [
        'lead_id' => $dental->id,
        'company_plan_id' => $this->physioPlan->id,
    ])->assertSessionHasErrors('company_plan_id');

    $this->assertDatabaseMissing('trials', ['lead_id' => $dental->id]);
});

it('prices an upsell only within the account\'s own specialty', function () {
    $dentalSmall = ($this->plan)('Dental Small', ['dental']);
    $dentalSmall->update(['price' => 1000, 'max_users' => 5, 'max_branches' => 1, 'billing_period' => 'monthly']);
    $physioMid = ($this->plan)('Physio Mid', ['physiotherapy']);
    $physioMid->update(['price' => 1500, 'max_users' => 10, 'max_branches' => 2, 'billing_period' => 'monthly']);
    $dentalBig = ($this->plan)('Dental Big', ['dental']);
    $dentalBig->update(['price' => 4000, 'max_users' => 20, 'max_branches' => 3, 'billing_period' => 'monthly']);

    /* Physio Mid is the cheapest bigger package, but it is not a Dental customer's to move to. */
    $upsell = app(UpsellEstimator::class)->annualUpsell($dentalSmall->fresh(), 4, 1);

    /*
     * The cheapest package that is bigger and is not another specialty's: the
     * ₹3,000 Dental Standard / Growth packages, not Physio Mid at ₹1,500 (which
     * would have given ₹6,000) and not Dental Big at ₹4,000.
     */
    expect($upsell)->toBe(round((3000 - 1000) * 12, 2))
        ->and($upsell)->not->toBe(round((1500 - 1000) * 12, 2));
});

/*
 * The package form: a package sells one specialty or none, and a sold package
 * keeps the product it was sold as.
 */
function packagePayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Brand New Package '.uniqid(),
        'price' => 2500,
        'billing_period' => 'monthly',
        'max_users' => 5,
        'max_doctors' => 2,
        'max_branches' => 1,
        'storage_limit_gb' => 10,
        'is_active' => true,
        'is_trial_available' => false,
        'module_keys' => [],
    ], $overrides);
}

it('creates a package for one specialty, and the catalogue then reads it as that specialty', function () {
    $admin = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->seller->id,
    ]), ['manage-packages', 'view-plans']);

    $this->actingAs($admin)->post(route('company.admin.packages.store'), packagePayload([
        'name' => 'Dental Growth', 'module_keys' => ['dental', 'billing'],
    ]))->assertSessionHasNoErrors();

    $created = CompanyPlan::where('name', 'Dental Growth')->firstOrFail();

    expect(app(PlanSpecialty::class)->label($created))->toBe('Dental');
});

it('refuses a package that sells two specialties at once', function () {
    $admin = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->seller->id,
    ]), ['manage-packages', 'view-plans']);

    $this->actingAs($admin)->post(route('company.admin.packages.store'), packagePayload([
        'name' => 'Everything Pack', 'module_keys' => ['dental', 'physiotherapy'],
    ]))->assertSessionHasErrors('module_keys');

    $this->assertDatabaseMissing('company_plans', ['name' => 'Everything Pack']);
});

it('refuses a second package with the same name', function () {
    $admin = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->seller->id,
    ]), ['manage-packages', 'view-plans']);

    $this->actingAs($admin)->post(route('company.admin.packages.store'), packagePayload(['name' => 'Dental Standard']))
        ->assertSessionHasErrors('name');
});

it('lets a package keep its own name when it is edited', function () {
    $admin = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->seller->id,
    ]), ['manage-packages', 'view-plans']);

    $this->actingAs($admin)->put(route('company.admin.packages.update', $this->dentalPlan), packagePayload([
        'name' => 'Dental Standard', 'module_keys' => ['dental'],
    ]))->assertSessionHasNoErrors();
});

it('will not switch the specialty of a package that already has subscribers', function () {
    $admin = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->seller->id,
    ]), ['manage-packages', 'view-plans']);

    CompanySubscription::factory()->create(['company_plan_id' => $this->dentalPlan->id]);

    $this->actingAs($admin)->put(route('company.admin.packages.update', $this->dentalPlan), packagePayload([
        'name' => 'Dental Standard', 'module_keys' => ['physiotherapy'],
    ]))->assertSessionHasErrors('module_keys');

    expect(app(PlanSpecialty::class)->modulesOfPlan($this->dentalPlan->fresh()))->toBe(['dental']);
});

it('gives the form the specialties and the ordinary modules as two separate lists', function () {
    $admin = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->seller->id,
    ]), ['manage-packages', 'view-plans']);

    $this->actingAs($admin)->get(route('company.admin.packages.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('specialtyModules', fn ($options) => collect($options)->pluck('key')->sort()->values()->all() === ['dental', 'physiotherapy'])
            ->where('features', fn ($features) => collect($features)->pluck('key')->intersect(['dental', 'physiotherapy'])->isEmpty()));
});
