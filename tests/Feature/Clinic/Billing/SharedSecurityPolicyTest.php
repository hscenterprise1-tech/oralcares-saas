<?php

use App\BranchStatus;
use App\ClinicPermission;
use App\ClinicRole;
use App\Models\Branch;
use App\Models\ClinicalEncounter;
use App\Models\ClinicEmployee;
use App\Models\ClinicMembership;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\DiscountRequest;
use App\Models\InventoryItem;
use App\Models\PatientBilling;
use App\Models\PatientBillingPayment;
use App\Models\SecurityAuditLog;
use App\Services\Clinical\EncounterWorkspace;
use App\Services\Inventory\ClinicInventory;
use App\Services\Staff\ClinicRolePermissions;
use App\Services\Treatment\CatalogPricing;
use App\Services\Treatment\PatientTreatments;
use App\Services\Treatment\TreatmentCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\TreatmentFixture;

/*
 * The shared money and catalogue rules, run once in a dental clinic and once
 * in a physiotherapy clinic, through the web routes themselves.
 */

dataset('products', ['dental', 'physiotherapy']);

/** A clinic selling one product, its members, and a signed consultation owing 8,000. */
function policyClinic(string $product): object
{
    test()->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $t = TreatmentFixture::make();
    $f = $t->f;
    giveAdminMoney($f->clinic, $f->owner);
    $f->clinic->update(['specialties' => [$product === 'dental' ? 'dental' : 'physiotherapy'], 'billing_config' => ['discount_limit_percent' => 10]]);
    $east = Branch::factory()->create(['clinic_id' => $f->clinic->id, 'name' => 'East', 'is_main' => false, 'status' => BranchStatus::Active]);
    $doctor = $product === 'dental' ? $f->doctorA : $t->physio;
    $procedure = $t->procedures[$product === 'dental' ? 'FIL' : 'PHY'];

    $member = function (ClinicRole $role, string $name, bool $staffRecord = true) use ($f): array {
        [$user, $session] = $f->memberWithRole($role);
        if ($staffRecord) {
            ClinicEmployee::create(['clinic_id' => $f->clinic->id, 'user_id' => $user->id, 'name' => $name, 'email' => str($name)->slug().'@example.com', 'status' => 'active']);
        }

        return [$user, $session];
    };
    $who = [
        'owner' => [$f->owner, $f->session],
        'branch admin' => $member(ClinicRole::ClinicAdmin, 'Branch Admin'),
        'doctor' => $member(ClinicRole::Doctor, 'Signed In Doctor'),
        'receptionist' => $member(ClinicRole::Receptionist, 'Desk'),
        'billing' => $member(ClinicRole::BillingStaff, 'Biller'),
        'no record' => $member(ClinicRole::Receptionist, 'Unlisted', false),
    ];
    $limited = ClinicMembership::query()->where('user_id', $who['branch admin'][0]->id)->sole();
    $limited->update(['has_all_branches_access' => false]);
    $limited->assignedBranches()->attach($f->branch->id);

    $owner = $t->actAsOwner();
    $catalog = app(TreatmentCatalog::class);
    $treatment = $catalog->createTreatment($f->clinic, ['specialty_key' => $product === 'dental' ? 'dental' : 'physiotherapy', 'code' => 'PLAN', 'name' => 'Agreed plan'], $owner);
    $version = $catalog->draftVersion($treatment, [
        'treatment_type' => 'multi_stage', 'charging_model' => 'upfront', 'targets' => [],
        'stages' => [['name' => 'First', 'procedures' => [['clinical_procedure_id' => $procedure->id]]], ['name' => 'Second', 'procedures' => [['clinical_procedure_id' => $procedure->id]]]],
    ], $owner);
    app(CatalogPricing::class)->set($f->clinic, 'catalog_treatment_version_id', $version->id, 8000, null, $owner);
    $version = $catalog->publish($version, $owner);

    $patient = $f->patient('Meera', 'Joshi');
    $started = app(PatientTreatments::class)->start($patient, $version, $doctor, $f->branch, $owner);
    $workspace = app(EncounterWorkspace::class);
    $encounter = $workspace->startForPatient($patient, $f->branch, $doctor);
    $workspace->autosave($encounter, ['chief_complaint' => 'Pain'], $encounter->fresh()->lock_version);
    $workspace->finalize($encounter, $doctor);
    DB::table('patient_treatments')->where('id', $started->id)->update(['encounter_id' => $encounter->id]);
    auth()->logout();

    return (object) [
        't' => $t, 'f' => $f, 'east' => $east, 'who' => $who, 'patient' => $patient, 'procedure' => $procedure,
        'treatment' => $treatment, 'line' => "treatment:{$started->id}", 'encounter' => ClinicalEncounter::withoutGlobalScopes()->findOrFail($encounter->id),
        'as' => fn (string $role) => test()->actingAs($who[$role][0])->withSession($who[$role][1]),
    ];
}

/** The billing desk asks for half off at checkout; returns the bill raised. */
function askForHalfOff(object $c, ?array $payment = null): PatientBilling
{
    ($c->as)('billing')->post(route('clinic.billing.checkout.store', $c->encounter), [
        'prices' => [$c->line => 8000], 'discount' => 4000, 'payment' => $payment,
    ])->assertSessionHasNoErrors()->assertRedirect();

    return PatientBilling::withoutGlobalScopes()->sole();
}

test('the desk cannot discount by default, at checkout or by the treatment charges request', function (string $product) {
    $c = policyClinic($product);

    ($c->as)('receptionist')->post(route('clinic.billing.checkout.store', $c->encounter), ['prices' => [$c->line => 8000], 'discount' => 100])->assertForbidden();
    ($c->as)('receptionist')->postJson("/clinic/patients/{$c->patient->id}/treatment-charges", ['charges' => [$c->line], 'discount' => 100])->assertForbidden();
    ($c->as)('receptionist')->get(route('clinic.billing.checkout', $c->encounter))->assertInertia(fn (Assert $page) => $page->where('can.discount', false));

    expect(PatientBilling::withoutGlobalScopes()->count())->toBe(0);
})->with('products');

test('the desk and the doctor cannot bill a line at another price', function (string $product, string $role) {
    $c = policyClinic($product);

    ($c->as)($role)->post(route('clinic.billing.checkout.store', $c->encounter), ['prices' => [$c->line => 1]])->assertForbidden();

    expect(PatientBilling::withoutGlobalScopes()->count())->toBe(0);
})->with('products')->with(['receptionist', 'doctor']);

test('over the limit the bill stays full and says so until the owner decides', function (string $product) {
    $c = policyClinic($product);
    $bill = askForHalfOff($c);

    expect((float) $bill->final_amount)->toBe(8000.0)->and((float) $bill->outstanding_balance)->toBe(8000.0);
    ($c->as)('billing')->get(route('clinic.billing.checkout', $c->encounter))->assertInertia(fn (Assert $page) => $page
        ->where('discount_limit_percent', 10)
        ->where('bills.0.outstanding', 8000)
        ->where('bills.0.discount_request', ['amount' => 4000, 'status' => 'pending']));
    ($c->as)('billing')->get(route('clinic.billing.bills.print', $bill))->assertOk()->assertSee('requested, waiting for approval');
    ($c->as)('billing')->get(route('clinic.billing.bills.print', ['bill' => $bill, 'layout' => 'receipt']))->assertOk()->assertSee('not yet approved');
    ($c->as)('owner')->get(route('clinic.billing.checkout', $c->encounter))->assertInertia(fn (Assert $page) => $page->where('discount_limit_percent', null));
})->with('products');

test('nobody but the owner decides it, the one who asked included', function (string $product, string $role) {
    $c = policyClinic($product);
    askForHalfOff($c);
    $request = DiscountRequest::withoutGlobalScopes()->sole();

    ($c->as)($role)->post(route('clinic.billing.discounts.approve', $request->id));

    expect($request->fresh()->status)->toBe(DiscountRequest::PENDING)
        ->and((float) PatientBilling::withoutGlobalScopes()->sole()->outstanding_balance)->toBe(8000.0);
})->with('products')->with(['billing', 'receptionist', 'doctor', 'branch admin']);

test('approval lowers what is payable on the screen, the invoice, the receipt and the audit log', function (string $product) {
    $c = policyClinic($product);
    $bill = askForHalfOff($c);

    ($c->as)('owner')->post(route('clinic.billing.discounts.approve', DiscountRequest::withoutGlobalScopes()->sole()->id))->assertSessionHasNoErrors();

    $bill = $bill->fresh();
    expect([(float) $bill->final_amount, (float) $bill->adjusted_amount, (float) $bill->outstanding_balance])->toBe([8000.0, 4000.0, 4000.0]);
    ($c->as)('billing')->get(route('clinic.billing.checkout', $c->encounter))->assertInertia(fn (Assert $page) => $page
        ->where('bills.0.outstanding', 4000)->where('bills.0.discount_request.status', 'approved'));
    foreach ([[], ['layout' => 'receipt']] as $layout) {
        ($c->as)('billing')->get(route('clinic.billing.bills.print', ['bill' => $bill, ...$layout]))->assertOk()
            ->assertSee('Approved discount')->assertSee('4,000')->assertDontSee('waiting for approval')->assertDontSee('not yet approved');
    }
    expect(SecurityAuditLog::query()->whereIn('event', ['billing.discount_asked', 'billing.discount_approved', 'billing.adjusted'])->distinct()->count('event'))->toBe(3);
})->with('products');

test('refusal leaves the original amount payable everywhere', function (string $product) {
    $c = policyClinic($product);
    $bill = askForHalfOff($c);

    ($c->as)('owner')->post(route('clinic.billing.discounts.reject', DiscountRequest::withoutGlobalScopes()->sole()->id))->assertSessionHasNoErrors();

    expect((float) $bill->fresh()->outstanding_balance)->toBe(8000.0)->and((float) $bill->fresh()->adjusted_amount)->toBe(0.0);
    ($c->as)('billing')->get(route('clinic.billing.checkout', $c->encounter))->assertInertia(fn (Assert $page) => $page->where('bills.0.discount_request.status', 'rejected'));
    ($c->as)('billing')->get(route('clinic.billing.bills.print', $bill))->assertOk()->assertDontSee('Approved discount')->assertDontSee('waiting for approval');
    expect(SecurityAuditLog::query()->where('event', 'billing.discount_rejected')->count())->toBe(1);
})->with('products');

test('once the full amount is paid the discount cannot be applied, and the owner is told why', function (string $product) {
    $c = policyClinic($product);
    $bill = askForHalfOff($c);
    ($c->as)('billing')->post(route('clinic.billing.payments.store', $bill), ['method' => 'cash', 'amount' => 8000])->assertSessionHasNoErrors();

    ($c->as)('owner')->post(route('clinic.billing.discounts.approve', DiscountRequest::withoutGlobalScopes()->sole()->id))
        ->assertSessionHasErrors(['discount' => 'Money has been taken on this bill since the discount was asked, and less is due than the discount. Refuse this request, then refund or adjust what is needed.']);

    expect((float) $bill->fresh()->adjusted_amount)->toBe(0.0)->and(PatientBillingPayment::withoutGlobalScopes()->count())->toBe(1)
        ->and(DiscountRequest::withoutGlobalScopes()->sole()->status)->toBe(DiscountRequest::PENDING);
})->with('products');

test('the full amount cannot be taken together with a discount that needs the owner', function (string $product) {
    $c = policyClinic($product);

    ($c->as)('billing')->post(route('clinic.billing.checkout.store', $c->encounter), [
        'prices' => [$c->line => 8000], 'discount' => 4000, 'payment' => ['method' => 'cash', 'amount' => 8000],
    ])->assertSessionHasErrors();

    expect(PatientBilling::withoutGlobalScopes()->count())->toBe(0)->and(PatientBillingPayment::withoutGlobalScopes()->count())->toBe(0);
})->with('products');

test('a login with no staff record is told why it cannot bill, and nothing is created for it', function (string $product) {
    $c = policyClinic($product);
    $staff = ClinicEmployee::withoutGlobalScopes()->count();

    ($c->as)('no record')->get(route('clinic.billing.checkout', $c->encounter))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('can.bill', false)
        ->where('can.discount', false)
        ->where('bill_blocked', fn (string $message) => str_contains($message, 'no staff record')));
    ($c->as)('no record')->post(route('clinic.billing.checkout.store', $c->encounter), ['prices' => [$c->line => 8000]])->assertSessionHasErrors('checkout');
    ($c->as)('receptionist')->get(route('clinic.billing.checkout', $c->encounter))->assertInertia(fn (Assert $page) => $page->where('bill_blocked', null)->where('can.bill', true));

    expect(ClinicEmployee::withoutGlobalScopes()->count())->toBe($staff)->and(PatientBilling::withoutGlobalScopes()->count())->toBe(0);
})->with('products');

test('a branch admin cannot change anything the branches share', function (string $product) {
    $c = policyClinic($product);
    // The plan sells stock, so a refusal below is about branch access, not the plan.
    $plan = CompanyPlan::factory()->create();
    $plan->features()->sync(collect(['patients', 'billing', 'inventory'])->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
    CompanySubscription::factory()->create(['clinic_id' => $c->f->clinic->id, 'company_plan_id' => $plan->id]);
    Permission::firstOrCreate(['name' => ClinicPermission::InventoryManage->value, 'guard_name' => 'web']);
    app(ClinicRolePermissions::class)->set($c->f->clinic, ClinicRole::ClinicAdmin, ClinicPermission::InventoryManage, true, $c->f->owner);
    $item = app(ClinicInventory::class)->createItem($c->f->clinic, $c->f->owner, ['name' => 'Gloves', 'category' => ClinicInventory::categories()->keys()->first(), 'unit' => 'box']);
    $admin = fn () => ($c->as)('branch admin');

    $admin()->putJson(route('admin.catalog.procedures.update', $c->procedure), ['name' => 'Renamed'])->assertForbidden();
    $admin()->postJson(route('admin.catalog.procedures.active', $c->procedure), ['active' => false])->assertForbidden();
    $admin()->postJson(route('admin.catalog.treatments.active', $c->treatment), ['active' => false])->assertForbidden();
    $admin()->postJson(route('admin.catalog.versions.store', $c->treatment), [])->assertForbidden();
    $admin()->put(route('clinic.inventory.items.update', $item->id), ['name' => 'Renamed', 'is_active' => false])->assertForbidden();
    $admin()->putJson(route('admin.settings.catalogue.update', ['kind' => 'allergy', 'key' => 'latex']), ['enabled' => false])->assertForbidden();

    expect($c->procedure->fresh()->only(['name', 'is_active']))->toBe(['name' => $c->procedure->name, 'is_active' => true])
        ->and($c->treatment->fresh()->is_active)->toBeTrue()
        ->and(InventoryItem::query()->withoutGlobalScopes()->findOrFail($item->id)->only(['name', 'is_active']))->toBe(['name' => 'Gloves', 'is_active' => true]);

    // The same admin, once given every branch.
    ClinicMembership::query()->where('user_id', $c->who['branch admin'][0]->id)->update(['has_all_branches_access' => true]);
    $admin()->put(route('clinic.inventory.items.update', $item->id), ['name' => 'Nitrile gloves'])->assertRedirect()->assertSessionHasNoErrors();
    expect(InventoryItem::query()->withoutGlobalScopes()->findOrFail($item->id)->name)->toBe('Nitrile gloves');
})->with('products');

test('a branch admin still bills a shared service at checkout', function (string $product) {
    $c = policyClinic($product);

    ($c->as)('branch admin')->post(route('clinic.billing.checkout.store', $c->encounter), ['prices' => [$c->line => 8000]])->assertSessionHasNoErrors()->assertRedirect();

    expect((float) PatientBilling::withoutGlobalScopes()->sole()->final_amount)->toBe(8000.0);
})->with('products');

test('a branch admin still prices their own branch and no other', function (string $product) {
    $c = policyClinic($product);
    $price = fn (?Branch $branch) => ($c->as)('branch admin')->postJson(route('admin.catalog.prices.store'), array_filter([
        'target' => 'clinical_procedure_id', 'target_id' => $c->procedure->id, 'amount' => 950, 'branch_id' => $branch?->id,
    ]));

    $price($c->f->branch)->assertCreated();
    $price($c->east)->assertForbidden();
    $price(null)->assertForbidden();
})->with('products');
