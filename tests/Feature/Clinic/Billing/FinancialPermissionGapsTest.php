<?php

use App\BranchStatus;
use App\ClinicPermission;
use App\ClinicRole;
use App\Models\Branch;
use App\Models\CatalogPriceVersion;
use App\Models\CatalogTreatment;
use App\Models\CatalogTreatmentVersion;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedure;
use App\Models\ClinicalProcedurePrice;
use App\Models\ClinicEmployee;
use App\Models\ClinicMembership;
use App\Models\ClinicPackage;
use App\Models\PatientBilling;
use App\Models\PatientBillingItem;
use App\Models\SecurityAuditLog;
use App\Services\Billing\EncounterCheckout;
use App\Services\ClinicContext;
use App\Services\ClinicRoleAssignmentService;
use App\Services\Onboarding\OnboardingContext;
use App\Services\Onboarding\Sections\BillingReceptionSection;
use App\Services\Onboarding\Sections\ServicesSection;
use App\Services\Reception\PatientFlowConfigService;
use App\Services\Reception\ReceptionCheckIn;
use App\Services\Staff\ClinicRolePermissions;
use App\Services\Treatment\CatalogPricing;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ReceptionFixture;

/*
 * Three money permissions, each enforced on the server:
 *  1. billing a line at another amount needs `price.override`;
 *  2. clinic-wide money settings need access to every branch;
 *  3. a price is set only where the member works, the clinic-wide one only
 *     with access to every branch.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make();
    giveAdminMoney($this->f->clinic, $this->f->owner);
    $this->east = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'East', 'is_main' => false, 'status' => BranchStatus::Active]);

    $member = function (ClinicRole $role, string $name): array {
        [$user, $session] = $this->f->memberWithRole($role);
        ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'name' => $name, 'email' => str($name)->slug().'@example.com', 'status' => 'active']);

        return [$user, $session];
    };
    $this->who = [
        'owner' => [$this->f->owner, $this->f->session],
        'admin' => $member(ClinicRole::ClinicAdmin, 'Admin'),
        'branch admin' => $member(ClinicRole::ClinicAdmin, 'Branch Admin'),
        'doctor' => $member(ClinicRole::Doctor, 'Dr Seen'),
        'receptionist' => $member(ClinicRole::Receptionist, 'Desk'),
        'billing' => $member(ClinicRole::BillingStaff, 'Biller'),
    ];
    // The all-branch admin holds the role at every branch (where patients pay is changed only by someone who does).
    app(ClinicRoleAssignmentService::class)->syncRoles($this->who['admin'][0], [ClinicRole::ClinicAdmin->value], [$this->f->branch, $this->east]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    // The branch admin is placed at the main branch only.
    $limited = ClinicMembership::query()->where('user_id', $this->who['branch admin'][0]->id)->sole();
    $limited->update(['has_all_branches_access' => false]);
    $limited->assignedBranches()->attach($this->f->branch->id);

    $this->me = ClinicEmployee::query()->where('user_id', $this->who['doctor'][0]->id)->sole();
    $this->me->practitionerProfile()->withoutGlobalScopes()->firstOrCreate(
        ['clinic_employee_id' => $this->me->id],
        ['clinic_id' => $this->f->clinic->id, 'organization_id' => $this->f->clinic->organization_id, 'specialty' => 'Dentist', 'is_active' => true],
    );
    $this->me->practitionerProfile()->withoutGlobalScopes()->update(['consultation_fee' => 500]);

    $this->scaling = ClinicalProcedure::create(['clinic_id' => $this->f->clinic->id, 'code' => 'SCL', 'name' => 'Scaling', 'category' => 'Preventive', 'is_active' => true]);
    ClinicalProcedurePrice::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => null, 'clinical_procedure_id' => $this->scaling->id, 'price' => 1200, 'is_available' => true]);
    $this->patient = $this->f->patient('Rahul', 'Sharma');

    $this->as = fn (string $role) => $this->actingAs($this->who[$role][0])->withSession($this->who[$role][1]);

    // A signed consultation: consultation 500 + scaling 1200.
    $this->signed = function (): ClinicalEncounter {
        app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $this->patient, doctor: $this->me);
        ($this->as)('doctor')->post(route('clinic.consultations.start-for-patient', $this->patient))->assertSessionHasNoErrors();
        $encounter = ClinicalEncounter::withoutGlobalScopes()->where('patient_id', $this->patient->id)->latest('id')->first();
        ($this->as)('doctor')->patchJson("/clinic/consultations/{$encounter->id}/draft", ['lock_version' => 0, 'chief_complaint' => 'Bleeding gums'])->assertOk();
        ($this->as)('doctor')->post("/clinic/consultations/{$encounter->id}/procedures", ['clinical_procedure_id' => $this->scaling->id])->assertSessionHasNoErrors();
        ($this->as)('doctor')->post("/clinic/consultations/{$encounter->id}/finalize")->assertSessionHasNoErrors();

        return $encounter->fresh();
    };
    $this->prices = function (ClinicalEncounter $encounter, ?float $consultation = null): array {
        $prices = collect(app(EncounterCheckout::class)->lines($encounter))->mapWithKeys(fn (array $line) => [$line['key'] => $line['unit_price']])->all();

        return $consultation === null ? $prices : [...$prices, 'consultation' => $consultation];
    };
    $this->checkout = fn (string $role, ClinicalEncounter $encounter, array $prices, float $discount = 0) => ($this->as)($role)
        ->post(route('clinic.billing.checkout.store', $encounter), ['prices' => $prices, 'discount' => $discount ?: null]);
    $this->grant = function (ClinicRole $role, ClinicPermission $permission): void {
        Permission::firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        app(ClinicRolePermissions::class)->set($this->f->clinic, $role, $permission, true, $this->f->owner);
    };
});

/* ---------------------------------------------------------------- 1. prices on a bill */

test('the doctor and the desk cannot change, zero or discount a line: 403 and nothing is written', function (string $role) {
    $encounter = ($this->signed)();

    foreach ([100.0, 0.0, 5000.0] as $amount) {
        ($this->checkout)($role, $encounter, ($this->prices)($encounter, $amount))->assertForbidden();
    }
    $procedureKey = collect(array_keys(($this->prices)($encounter)))->first(fn (string $key) => $key !== 'consultation');
    ($this->checkout)($role, $encounter, [...($this->prices)($encounter), $procedureKey => 1])->assertForbidden();
    ($this->checkout)($role, $encounter, ($this->prices)($encounter), 100)->assertForbidden();

    expect(PatientBilling::withoutGlobalScopes()->count())->toBe(0)
        ->and(PatientBillingItem::withoutGlobalScopes()->count())->toBe(0)
        ->and(SecurityAuditLog::query()->where('event', 'billing.price_overridden')->count())->toBe(0);
})->with(['doctor', 'receptionist']);

test('a refused price leaves the request key free and the desk can still bill at the clinic\'s amounts', function (string $role) {
    $encounter = ($this->signed)();
    $send = fn (array $prices) => ($this->as)($role)->post(route('clinic.billing.checkout.store', $encounter), ['prices' => $prices, 'idempotency_key' => 'gap-key-00001']);

    $send(($this->prices)($encounter, 0))->assertForbidden();
    $send(($this->prices)($encounter))->assertSessionHasNoErrors();

    expect((float) PatientBilling::withoutGlobalScopes()->sole()->final_amount)->toBe(1700.0)
        ->and(SecurityAuditLog::query()->where('event', 'billing.price_overridden')->count())->toBe(0);
})->with(['doctor', 'receptionist']);

test('owner, admins and billing staff may change a price, and it is audited with both amounts', function (string $role) {
    $encounter = ($this->signed)();

    ($this->checkout)($role, $encounter, ($this->prices)($encounter, 300))->assertSessionHasNoErrors()->assertRedirect();

    $bill = PatientBilling::withoutGlobalScopes()->sole();
    $audit = SecurityAuditLog::query()->where('event', 'billing.price_overridden')->sole();
    expect((float) $bill->final_amount)->toBe(1500.0)
        ->and($audit->actor_user_id)->toBe($this->who[$role][0]->id)
        ->and($audit->context['lines'])->toEqual([['line' => 'consultation', 'from' => 500, 'to' => 300]]);
})->with(['owner', 'admin', 'branch admin', 'billing']);

test('a role the owner explicitly gives price.override may change a price', function (ClinicRole $clinicRole, string $role) {
    ($this->grant)($clinicRole, ClinicPermission::PriceOverride);
    $encounter = ($this->signed)();

    ($this->checkout)($role, $encounter, ($this->prices)($encounter, 0))->assertSessionHasNoErrors();

    expect((float) PatientBilling::withoutGlobalScopes()->sole()->final_amount)->toBe(1200.0)
        ->and(SecurityAuditLog::query()->where('event', 'billing.price_overridden')->count())->toBe(1);
})->with([[ClinicRole::Receptionist, 'receptionist'], [ClinicRole::Doctor, 'doctor']]);

test('the service itself refuses a changed price without the permission, or with no known actor', function () {
    $encounter = ($this->signed)();
    $prices = ($this->prices)($encounter, 1);
    app(ClinicContext::class)->setMembership(ClinicMembership::query()->where('user_id', $this->who['doctor'][0]->id)->sole());
    auth()->logout();

    foreach ([$this->who['doctor'][0], null] as $actor) {
        expect(fn () => app(EncounterCheckout::class)->bill($encounter, $prices, $this->me, 0, $actor))->toThrow(AuthorizationException::class);
    }
    expect(PatientBilling::withoutGlobalScopes()->count())->toBe(0);
});

test('the desk has no discount on a standard role; billing staff keep theirs', function () {
    expect(ClinicRole::Receptionist->permissions())->not->toContain('discount.apply', 'price.override')
        ->and(ClinicRole::Doctor->permissions())->not->toContain('discount.apply', 'price.override')
        ->and(ClinicRole::BillingStaff->permissions())->toContain('discount.apply', 'price.override')
        // Nor does the administrator role by itself: the owner gives money permissions.
        ->and(ClinicRole::ClinicAdmin->permissions())->not->toContain('discount.apply', 'price.override');

    $encounter = ($this->signed)();
    ($this->checkout)('billing', $encounter, ($this->prices)($encounter), 100)->assertSessionHasNoErrors();

    expect((float) PatientBilling::withoutGlobalScopes()->sole()->final_amount)->toBe(1600.0);
});

/* ---------------------------------------------------------------- 2. clinic-wide money settings */

beforeEach(function () {
    $this->billingForm = ['tax_mode' => 'none', 'tax_percent' => 0, 'payment_methods' => ['cash', 'upi'], 'registration_fee' => null, 'receipt_footer' => null, 'upi_id' => 'clinic@okaxis'];
});

test('only someone with access to every branch changes the billing settings and the UPI ID', function (string $role) {
    // Where patients pay changes only after the owner (or an administrator) has confirmed their password.
    [$user, $session] = $this->who[$role];
    $this->actingAs($user)->withSession($role === 'owner' ? withOwnerMode($session) : withAdminConfirmed($session))
        ->put(route('admin.settings.billing'), $this->billingForm)->assertSessionHasNoErrors()->assertRedirect();

    expect($this->f->clinic->fresh()->billing_config['upi_id'])->toBe('clinic@okaxis')
        ->and(SecurityAuditLog::query()->where('event', 'settings.billing_updated')->count())->toBe(1);
})->with(['owner', 'admin']);

test('a branch-limited admin, doctor, desk and billing staff are refused and nothing changes', function (string $role) {
    $this->f->clinic->update(['billing_config' => ['upi_id' => 'real@okaxis', 'tax_mode' => 'none']]);
    $before = $this->f->clinic->fresh()->billing_config;

    ($this->as)($role)->put(route('admin.settings.billing'), [...$this->billingForm, 'upi_id' => 'mine@okaxis'])->assertForbidden();
    ($this->as)($role)->put(route('admin.settings.check-in'), ['payment' => 'at_check_in'])->assertForbidden();

    expect($this->f->clinic->fresh()->billing_config)->toBe($before)
        ->and(app(PatientFlowConfigService::class)->checkIn($this->f->clinic->fresh())['payment'])->toBe('after_consultation')
        ->and(SecurityAuditLog::query()->where('event', 'settings.billing_updated')->count())->toBe(0);
})->with(['branch admin', 'doctor', 'receptionist', 'billing']);

test('a branch-limited admin can still save the non-money front desk choices, and sees money controls locked', function () {
    ($this->as)('branch admin')->put(route('admin.settings.check-in'), ['visit_reason' => 'required', 'payment' => 'after_consultation', 'show_fee' => true])
        ->assertSessionHasNoErrors()->assertRedirect();
    ($this->as)('branch admin')->get(route('admin.settings.index'))->assertInertia(fn (Assert $page) => $page->where('canManageMoney', false));
    ($this->as)('owner')->get(route('admin.settings.index'))->assertInertia(fn (Assert $page) => $page->where('canManageMoney', true));

    expect(app(PatientFlowConfigService::class)->checkIn($this->f->clinic->fresh())['visit_reason'])->toBe('required');
});

test('onboarding cannot write clinic-wide billing or prices for a branch-limited admin', function (string $section, array $data) {
    $user = $this->who['branch admin'][0];
    $this->actingAs($user);
    app(ClinicContext::class)->setMembership(ClinicMembership::query()->where('user_id', $user->id)->sole());
    $context = (new ReflectionClass(OnboardingContext::class))->newInstanceWithoutConstructor();
    $before = $this->f->clinic->fresh()->billing_config;

    expect(fn () => app($section)->apply($context, $data))->toThrow(HttpException::class)
        ->and($this->f->clinic->fresh()->billing_config)->toBe($before)
        ->and(CatalogPriceVersion::withoutGlobalScopes()->count())->toBe(0);
})->with([[BillingReceptionSection::class, []], [ServicesSection::class, ['services' => []]]]);

/* ---------------------------------------------------------------- 3. catalogue prices */

beforeEach(function () {
    $this->priced = function (): void {
        $pricing = app(CatalogPricing::class);
        $pricing->set($this->f->clinic, 'clinical_procedure_id', $this->scaling->id, 1000);
        $pricing->set($this->f->clinic, 'clinical_procedure_id', $this->scaling->id, 1100, $this->f->branch);
        $pricing->set($this->f->clinic, 'clinical_procedure_id', $this->scaling->id, 1200, $this->east);
    };

    $this->setPrice = fn (string $role, float $amount, ?Branch $branch = null) => ($this->as)($role)->postJson(route('admin.catalog.prices.store'), array_filter([
        'target' => 'clinical_procedure_id', 'target_id' => $this->scaling->id, 'amount' => $amount, 'branch_id' => $branch?->id,
    ], fn ($value) => $value !== null));
    // Clinic-wide, main, east.
    $this->inForce = fn () => collect([null, $this->f->branch->id, $this->east->id])->map(fn (?int $branch) => (float) CatalogPriceVersion::withoutGlobalScopes()
        ->where('clinical_procedure_id', $this->scaling->id)->where('branch_id', $branch)->whereNull('effective_to')->sole()->amount)->all();
});

test('a branch-limited admin prices their own branch only; other branches and the clinic price are refused', function () {
    ($this->priced)();
    ($this->setPrice)('branch admin', 1, $this->east)->assertForbidden();
    ($this->setPrice)('branch admin', 1)->assertForbidden();
    expect(($this->inForce)())->toBe([1000.0, 1100.0, 1200.0])
        ->and(CatalogPriceVersion::withoutGlobalScopes()->count())->toBe(3);

    ($this->setPrice)('branch admin', 1150, $this->f->branch)->assertCreated();

    expect(($this->inForce)())->toBe([1000.0, 1150.0, 1200.0])
        ->and(SecurityAuditLog::query()->where('event', 'catalog.price.set')->where('actor_user_id', $this->who['branch admin'][0]->id)->count())->toBe(1);
});

test('owner and admin set any price, and a clinic price leaves each branch\'s own price alone', function (string $role) {
    ($this->priced)();
    ($this->setPrice)($role, 900)->assertCreated();
    ($this->setPrice)($role, 1300, $this->east)->assertCreated();

    expect(($this->inForce)())->toBe([900.0, 1100.0, 1300.0]);
})->with(['owner', 'admin']);

test('doctor, desk and billing staff cannot change a catalogue price', function (string $role) {
    ($this->priced)();
    ($this->setPrice)($role, 1)->assertForbidden();
    ($this->setPrice)($role, 1, $this->f->branch)->assertForbidden();

    expect(($this->inForce)())->toBe([1000.0, 1100.0, 1200.0])
        ->and(CatalogPriceVersion::withoutGlobalScopes()->count())->toBe(3);
})->with(['doctor', 'receptionist', 'billing']);

test('packages and the ready-made list set clinic-wide prices, so a branch-limited admin is refused', function () {
    $package = ['name' => 'Clean', 'price' => 900, 'procedure_ids' => [$this->scaling->id]];
    ($this->as)('owner')->post(route('admin.catalog.packages.store'), $package)->assertSessionHasNoErrors();
    $made = ClinicPackage::query()->sole();

    ($this->as)('branch admin')->post(route('admin.catalog.packages.store'), $package)->assertForbidden();
    ($this->as)('branch admin')->put(route('admin.catalog.packages.update', $made->id), [...$package, 'price' => 1])->assertForbidden();
    ($this->as)('branch admin')->postJson(route('admin.catalog.procedures.library'), ['codes' => ['DEN-CONS']])->assertForbidden();

    expect(ClinicPackage::query()->count())->toBe(1)
        ->and((float) $made->fresh()->price)->toBe(900.0)
        ->and(ClinicalProcedure::withoutGlobalScopes()->where('code', 'DEN-CONS')->exists())->toBeFalse();
});

test('the price list offers a branch-limited admin only their branch and no clinic price', function () {
    ($this->as)('branch admin')->get(route('admin.catalog.index'))->assertInertia(fn (Assert $page) => $page
        ->where('can_price_clinic', false)->has('branches', 1)->where('branches.0.id', $this->f->branch->id));
    ($this->as)('owner')->get(route('admin.catalog.index'))->assertInertia(fn (Assert $page) => $page
        ->where('can_price_clinic', true)->has('branches', 2));
});

/* ---------------------------------------------------------------- the role migration (prepared, not run on real databases) */

test('the role migration gives price.override to admin and billing and takes the desk\'s discount, both ways', function () {
    setPermissionsTeamId(null);
    $migration = require base_path('database/migrations/2026_12_14_232421_add_price_override_permission_and_remove_reception_discount.php');
    Role::query()->where('name', ClinicRole::Receptionist->value)->whereNull('branch_id')->sole()
        ->givePermissionTo(Permission::firstOrCreate(['name' => 'discount.apply', 'guard_name' => 'web']));
    foreach ([ClinicRole::ClinicAdmin, ClinicRole::BillingStaff] as $role) {
        Role::query()->where('name', $role->value)->whereNull('branch_id')->sole()->revokePermissionTo('price.override');
    }
    $held = function (ClinicRole $role): array {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return Role::query()->where('name', $role->value)->whereNull('branch_id')->sole()->permissions()->pluck('name')->sort()->values()->all();
    };
    $before = collect(ClinicRole::cases())->mapWithKeys(fn (ClinicRole $role) => [$role->value => $held($role)])->all();

    $migration->up();
    $migration->up();

    expect($held(ClinicRole::ClinicAdmin))->toContain('price.override')
        ->and($held(ClinicRole::BillingStaff))->toContain('price.override')
        ->and($held(ClinicRole::Receptionist))->not->toContain('discount.apply', 'price.override')
        ->and($held(ClinicRole::Doctor))->toBe($before['Doctor']);

    $migration->down();
    foreach (ClinicRole::cases() as $role) {
        expect($held($role))->toBe($before[$role->value]);
    }
});

/* ---------------------------------------------------------------- 4. doctor fee and shared services */

test('a consultation fee is changed only with access to every branch, and the old and new fee are audited', function () {
    $url = route('admin.employees.professional', $this->me->id);
    $fee = fn () => (float) $this->me->practitionerProfile()->withoutGlobalScopes()->value('consultation_fee');

    ($this->as)('branch admin')->put($url, ['consultation_fee' => 1])->assertForbidden();
    ($this->as)('branch admin')->put($url, [])->assertForbidden();
    expect($fee())->toBe(500.0);

    // Saving other details with the fee as it is stays open to them.
    ($this->as)('branch admin')->put($url, ['consultation_fee' => 500, 'bio' => 'Root canals'])->assertRedirect()->assertSessionHasNoErrors();
    ($this->as)('admin')->put($url, ['consultation_fee' => 650])->assertRedirect()->assertSessionHasNoErrors();

    $audit = SecurityAuditLog::query()->where('event', 'practitioner.profile_updated')->latest('id')->first();
    expect($fee())->toBe(650.0)
        ->and($audit->context['consultation_fee'])->toEqual(['from' => 500, 'to' => 650]);
});

test('a branch-limited admin cannot rename, switch off or re-stock a shared service, or create a treatment', function () {
    $id = $this->scaling->id;
    $body = ['code' => 'SCL', 'name' => 'Renamed', 'category' => 'Preventive'];
    $as = fn () => ($this->as)('branch admin');

    $as()->putJson(route('admin.catalog.procedures.update', $id), $body)->assertForbidden();
    $as()->postJson(route('admin.catalog.procedures.active', $id), ['active' => false])->assertForbidden();
    $as()->putJson(route('admin.catalog.procedures.materials', $id), ['materials' => []])->assertForbidden();
    $as()->postJson(route('admin.catalog.treatments.store'), ['specialty_key' => 'dental', 'code' => 'RCT', 'name' => 'Root Canal'])->assertForbidden();

    expect($this->scaling->fresh())->name->toBe('Scaling')->is_active->toBeTrue()
        ->and(CatalogTreatment::withoutGlobalScopes()->count())->toBe(0);

    ($this->as)('admin')->putJson(route('admin.catalog.procedures.update', $id), $body)->assertOk();
    ($this->as)('admin')->postJson(route('admin.catalog.procedures.active', $id), ['active' => false])->assertOk();

    expect($this->scaling->fresh())->name->toBe('Renamed')->is_active->toBeFalse();
});

test('a branch-limited admin still sets a treatment price for their own branch only', function () {
    $treatment = CatalogTreatment::query()->create(['clinic_id' => $this->f->clinic->id, 'specialty_key' => 'dental', 'code' => 'RCT', 'name' => 'Root Canal', 'is_active' => true]);
    $version = CatalogTreatmentVersion::query()->withoutGlobalScopes()->create(['clinic_id' => $this->f->clinic->id, 'catalog_treatment_id' => $treatment->id, 'version' => 1, 'status' => 'draft', 'treatment_type' => 'single', 'charging_model' => 'upfront']);
    $price = fn (?Branch $branch) => ($this->as)('branch admin')->postJson(route('admin.catalog.prices.store'), array_filter(['target' => 'catalog_treatment_version_id', 'target_id' => $version->id, 'amount' => 5000, 'branch_id' => $branch?->id]));

    $price($this->east)->assertForbidden();
    $price(null)->assertForbidden();
    $price($this->f->branch)->assertCreated();

    expect(CatalogPriceVersion::withoutGlobalScopes()->where('catalog_treatment_version_id', $version->id)->pluck('branch_id')->all())->toBe([$this->f->branch->id]);
});
