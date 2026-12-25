<?php

use App\BranchStatus;
use App\ClinicPermission;
use App\ClinicRole;
use App\Models\Branch;
use App\Models\CatalogPriceVersion;
use App\Models\ClinicalProcedure;
use App\Models\ClinicConsentType;
use App\Models\ClinicConsentTypeVersion;
use App\Models\ClinicEmployee;
use App\Models\ClinicExpense;
use App\Models\ClinicExpenseCategory;
use App\Models\ClinicMembership;
use App\Models\ClinicRecurringExpense;
use App\Models\ClinicSettingAudit;
use App\Models\ClinicVendor;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\ConsentRecord;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryPurchaseOrder;
use App\Models\InventoryVendor;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Services\Clinical\ClinicalCatalogue;
use App\Services\ClinicRoleAssignmentService;
use App\Services\Inventory\ClinicInventory;
use App\Services\Inventory\ClinicPurchasing;
use App\Services\Patient\ConsentTypes;
use App\Services\Staff\ClinicRolePermissions;
use App\Services\Treatment\ServiceLibrary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\TreatmentFixture;

/*
 * Stock items, suppliers, clinical lists, consent wording, services and expense
 * categories are one for every branch: only the owner or a member with access to every branch creates or
 * changes them, whatever their role allows. Branch work with them is as before.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
});

/** A clinic of one product with two branches; every member has the permissions a change needs where the role can hold them. */
function sharedMasterClinic(string $product): object
{
    $t = TreatmentFixture::make();
    $f = $t->f;
    giveAdminMoney($f->clinic, $f->owner);
    $f->clinic->update(['specialties' => [$product === 'dental' ? 'dental' : 'physiotherapy']]);
    $east = Branch::factory()->create(['clinic_id' => $f->clinic->id, 'name' => 'East', 'is_main' => false, 'status' => BranchStatus::Active]);

    $plan = CompanyPlan::factory()->create();
    $plan->features()->sync(collect(['patients', 'appointments', 'billing', 'inventory', 'expenses', 'reports'])->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
    CompanySubscription::factory()->create(['clinic_id' => $f->clinic->id, 'company_plan_id' => $plan->id]);

    $member = function (ClinicRole $role, string $name, bool $allBranches) use ($f): array {
        [$user, $session] = $f->memberWithRole($role);
        ClinicEmployee::create(['clinic_id' => $f->clinic->id, 'user_id' => $user->id, 'name' => $name, 'email' => str($name)->slug().'@example.com', 'status' => 'active']);
        $membership = ClinicMembership::query()->where('user_id', $user->id)->sole();
        $membership->update(['has_all_branches_access' => $allBranches]);
        if ($allBranches) {
            app(ClinicRoleAssignmentService::class)->syncRoles($user, [$role->value], $f->clinic->branches()->withoutGlobalScopes()->get());
        } else {
            $membership->assignedBranches()->sync([$f->branch->id]);
        }

        return [$user, $session];
    };
    $who = [
        'owner' => [$f->owner, $f->session],
        'all branches' => $member(ClinicRole::ClinicAdmin, 'Every Branch Admin', true),
        'branch admin' => $member(ClinicRole::ClinicAdmin, 'Branch Admin', false),
        'receptionist' => $member(ClinicRole::Receptionist, 'Desk', false),
        'doctor' => $member(ClinicRole::Doctor, 'Signed In Doctor', false),
        'billing' => $member(ClinicRole::BillingStaff, 'Biller', false),
    ];

    $inventory = app(ClinicInventory::class);
    $item = $inventory->createItem($f->clinic, $f->owner, ['name' => 'Gloves', 'category' => ClinicInventory::categories()->keys()->first(), 'unit' => 'box']);
    $supplier = app(ClinicPurchasing::class)->saveSupplier($f->clinic, $f->owner, ['name' => 'Dental Depot']);
    $consent = app(ConsentTypes::class)->add($f->clinic, 'Treatment consent', 'I agree to the treatment.', null, $f->owner);

    $entry = app(ClinicalCatalogue::class)->addCustom($f->clinic, $f->owner, 'allergy', 'Latex');

    return (object) [
        'entry' => $entry, 'service' => $t->procedures[$product === 'dental' ? 'FIL' : 'PHY'], 'f' => $f, 'east' => $east, 'who' => $who, 'item' => $item, 'supplier' => $supplier, 'consent' => $consent,
        'as' => fn (string $role) => test()->actingAs($who[$role][0])->withSession($who[$role][1]),
    ];
}

/** Every write to a shared list, as one member, keyed by what it is. */
function sharedWrites(object $c, string $role): array
{
    $as = fn () => ($c->as)($role);
    $category = ClinicInventory::categories()->keys()->first();

    return [
        'new item' => fn () => $as()->post(route('clinic.inventory.items.store'), ['name' => 'Cotton', 'category' => $category, 'unit' => 'pack']),
        'rename item' => fn () => $as()->put(route('clinic.inventory.items.update', $c->item->id), ['name' => 'Nitrile gloves']),
        'new supplier' => fn () => $as()->post(route('clinic.inventory.suppliers.store'), ['name' => 'Smile Traders']),
        'change supplier' => fn () => $as()->put(route('clinic.inventory.suppliers.update', $c->supplier->id), ['name' => 'Dental Depot', 'is_active' => false]),
        'supplier typed on a delivery' => fn () => $as()->post(route('clinic.inventory.receive', $c->item->id), ['quantity' => 2, 'vendor_name' => 'Unheard Of Ltd']),
        'expense vendor' => fn () => $as()->post(route('clinic.expenses.vendors.store'), ['name' => 'Water Supply']),
        'new consent' => fn () => $as()->post(route('admin.consents.store'), ['label' => 'Photo consent', 'text' => 'Photos may be taken.']),
        'change wording' => fn () => $as()->put(route('admin.consents.update', $c->consent->id), ['label' => 'Treatment consent', 'text' => 'I agree to everything.']),
        'switch consent off' => fn () => $as()->post(route('admin.consents.active', $c->consent->id), ['active' => false]),
        'new list entry' => fn () => $as()->postJson(route('admin.settings.catalogue.store', ['kind' => 'allergy']), ['name' => 'Chalk dust']),
        'change list entry' => fn () => $as()->putJson(route('admin.settings.catalogue.update', ['kind' => 'allergy', 'key' => $c->entry]), ['name' => 'Latex rubber']),
        'remove list entry' => fn () => $as()->putJson(route('admin.settings.catalogue.update', ['kind' => 'allergy', 'key' => $c->entry]), ['archived' => true]),
        'new service' => fn () => $as()->postJson(route('admin.catalog.procedures.store'), ['code' => 'NEW1', 'name' => 'New service', 'category' => 'General']),
        'rename service' => fn () => $as()->putJson(route('admin.catalog.procedures.update', $c->service), ['code' => $c->service->code, 'name' => 'Renamed service']),
        'service materials' => fn () => $as()->putJson(route('admin.catalog.procedures.materials', $c->service), ['materials' => []]),
        'switch service off' => fn () => $as()->postJson(route('admin.catalog.procedures.active', $c->service), ['active' => false]),
        'library import, one' => fn () => $as()->postJson(route('admin.catalog.procedures.library'), ['codes' => [libraryCodes($c)[0]]]),
        'library import, the rest' => fn () => $as()->postJson(route('admin.catalog.procedures.library'), ['codes' => libraryCodes($c)]),
        'new expense category' => fn () => $as()->post(route('clinic.expenses.categories.store'), ['name' => 'Laundry']),
        // Last: nothing is delivered to a retired item.
        'retire item' => fn () => $as()->put(route('clinic.inventory.items.update', $c->item->id), ['is_active' => false]),
    ];
}

/** The ready-made services this clinic does not have yet. */
function libraryCodes(object $c): array
{
    return array_column(app(ServiceLibrary::class)->missingFor($c->f->clinic->fresh()), 'code');
}

/** Everything shared, as it stands. */
function sharedState(object $c): array
{
    return [
        'items' => InventoryItem::query()->withoutGlobalScopes()->where('clinic_id', $c->f->clinic->id)->orderBy('id')->get(['name', 'is_active'])->toArray(),
        'suppliers' => InventoryVendor::query()->withoutGlobalScopes()->where('clinic_id', $c->f->clinic->id)->orderBy('id')->get(['name', 'is_active'])->toArray(),
        'expense vendors' => ClinicVendor::query()->withoutGlobalScopes()->where('clinic_id', $c->f->clinic->id)->count(),
        'consents' => ClinicConsentType::query()->withoutGlobalScopes()->where('clinic_id', $c->f->clinic->id)->orderBy('id')->get(['label', 'is_active', 'current_version'])->toArray(),
        'wordings' => ClinicConsentTypeVersion::query()->withoutGlobalScopes()->where('clinic_id', $c->f->clinic->id)->count(),
        'services' => ClinicalProcedure::query()->withoutGlobalScopes()->where('clinic_id', $c->f->clinic->id)->orderBy('id')->get(['name', 'is_active'])->toArray(),
        'service prices' => CatalogPriceVersion::query()->withoutGlobalScopes()->where('clinic_id', $c->f->clinic->id)->count(),
        'expense categories' => ClinicExpenseCategory::query()->withoutGlobalScopes()->where('clinic_id', $c->f->clinic->id)->count(),
        'list changes' => ClinicSettingAudit::query()->withoutGlobalScopes()->where('clinic_id', $c->f->clinic->id)->count(),
    ];
}

test('a member limited to some branches, or without the permission, changes nothing shared', function (string $product, string $role) {
    $c = sharedMasterClinic($product);
    $before = sharedState($c);

    foreach (sharedWrites($c, $role) as $what => $send) {
        expect($send()->getStatusCode())->toBe(403, "{$role}: {$what}");
    }

    expect(sharedState($c))->toBe($before);
})->with(['dental', 'physiotherapy'])->with(['branch admin', 'receptionist', 'doctor', 'billing']);

test('the owner and an all-branch member make every change, each one on record', function (string $product, string $role) {
    $c = sharedMasterClinic($product);

    foreach (sharedWrites($c, $role) as $what => $send) {
        expect($send()->getStatusCode())->toBeIn([200, 201, 302], "{$role}: {$what}");
    }

    $events = SecurityAuditLog::query()->where('clinic_id', $c->f->clinic->id)->where('actor_user_id', $c->who[$role][0]->id)->pluck('event')->unique()->values()->all();
    expect($events)->toContain('inventory.item_created', 'inventory.item_updated', 'inventory.supplier_saved', 'expense.vendor_saved', 'consent_type.created', 'consent_type.updated', 'consent_type.deactivated', 'catalog.procedure.created', 'catalog.procedure.updated', 'expense.category_saved')
        ->and(ClinicSettingAudit::query()->withoutGlobalScopes()->where('user_id', $c->who[$role][0]->id)->count())->toBeGreaterThanOrEqual(3)
        ->and(InventoryVendor::query()->withoutGlobalScopes()->where('name', 'Unheard Of Ltd')->exists())->toBeTrue();
})->with(['dental', 'physiotherapy'])->with(['owner', 'all branches']);

test('a changed wording is a new version and a signed consent keeps the one it was given against', function (string $product) {
    $c = sharedMasterClinic($product);
    $patient = $c->f->patient('Meera', 'Joshi');
    // Seen at the main branch, so its branch-limited desk may open the record.
    DB::table('patient_branch_activity')->insert(['clinic_id' => $c->f->clinic->id, 'patient_id' => $patient->id, 'branch_id' => $c->f->branch->id, 'first_seen_at' => now(), 'last_seen_at' => now(), 'first_source' => 'test', 'created_at' => now(), 'updated_at' => now()]);
    ($c->as)('receptionist')->postJson("/clinic/patients/{$patient->id}/consents", ['type' => $c->consent->key, 'method' => ConsentRecord::METHODS[0]])->assertCreated();
    $signed = ConsentRecord::query()->withoutGlobalScopes()->sole();

    ($c->as)('owner')->put(route('admin.consents.update', $c->consent->id), ['label' => 'Treatment consent', 'text' => 'A new wording.'])->assertSessionHasNoErrors();

    $old = ClinicConsentTypeVersion::query()->withoutGlobalScopes()->where('clinic_consent_type_id', $c->consent->id)->where('version', $signed->consent_version)->sole();
    expect($old->text)->toBe('I agree to the treatment.')
        ->and($signed->fresh()->text_hash)->toBe(hash('sha256', 'I agree to the treatment.'))
        ->and($signed->fresh()->consent_version)->toBe('1')
        ->and($c->consent->fresh()->current_version)->toBe(2);
})->with(['dental', 'physiotherapy']);

test('branch purchasing with the shared items and suppliers is as before', function (string $product) {
    $c = sharedMasterClinic($product);
    $admin = fn () => ($c->as)('branch admin');

    $admin()->post(route('clinic.inventory.receive', $c->item->id), ['quantity' => 10, 'vendor_id' => $c->supplier->id])->assertSessionHasNoErrors()->assertRedirect();
    // The same supplier, typed out, is not a new one.
    $admin()->post(route('clinic.inventory.receive', $c->item->id), ['quantity' => 1, 'vendor_name' => 'Dental Depot'])->assertSessionHasNoErrors()->assertRedirect();
    $admin()->post(route('clinic.inventory.use', $c->item->id), ['quantity' => 3])->assertSessionHasNoErrors()->assertRedirect();
    $admin()->post(route('clinic.inventory.orders.store'), ['vendor_id' => $c->supplier->id, 'lines' => [['item_id' => $c->item->id, 'quantity' => 5]]])->assertSessionHasNoErrors()->assertRedirect();
    $batch = InventoryBatch::query()->withoutGlobalScopes()->where('branch_id', $c->f->branch->id)->sole();
    $admin()->post(route('clinic.inventory.adjust', $batch->id), ['reason' => array_key_first(ClinicInventory::ADJUSTMENT_REASONS), 'quantity' => 6])->assertSessionHasNoErrors()->assertRedirect();

    expect((float) $batch->fresh()->current_quantity)->toBe(6.0)
        ->and(InventoryPurchaseOrder::query()->withoutGlobalScopes()->sole()->branch_id)->toBe($c->f->branch->id)
        ->and(InventoryVendor::query()->withoutGlobalScopes()->count())->toBe(1);
    $admin()->get(route('admin.consents.index'))->assertOk();
})->with(['dental', 'physiotherapy']);

test('a branch admin cannot reach another branch\'s stock or orders', function (string $product) {
    $c = sharedMasterClinic($product);
    $inventory = app(ClinicInventory::class);
    $inventory->receive($c->f->clinic, $c->east, $c->f->owner, $c->item, 8, ['vendor_id' => $c->supplier->id]);
    $order = app(ClinicPurchasing::class)->order($c->f->clinic, $c->east, $c->f->owner, $c->supplier->id, [['item_id' => $c->item->id, 'quantity' => 5]]);
    $batch = InventoryBatch::query()->withoutGlobalScopes()->where('branch_id', $c->east->id)->sole();
    $admin = fn () => ($c->as)('branch admin');

    $admin()->post(route('clinic.inventory.adjust', $batch->id), ['reason' => array_key_first(ClinicInventory::ADJUSTMENT_REASONS), 'quantity' => 0])->assertNotFound();
    $admin()->post(route('clinic.inventory.orders.receive', $order->id), ['lines' => [['line_id' => $order->items()->value('id'), 'quantity' => 5]]])->assertNotFound();
    $admin()->post(route('clinic.inventory.orders.cancel', $order->id))->assertNotFound();

    expect((float) $batch->fresh()->current_quantity)->toBe(8.0)->and($order->fresh()->status)->toBe($order->status);
})->with(['dental', 'physiotherapy']);

test('a role grant alone does not open the shared lists to a branch-limited member', function (string $product) {
    $c = sharedMasterClinic($product);
    foreach ([ClinicPermission::InventoryManage, ClinicPermission::SettingsManage, ClinicPermission::ExpenseManage, ClinicPermission::CatalogManage] as $permission) {
        Permission::firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        app(ClinicRolePermissions::class)->set($c->f->clinic, ClinicRole::Receptionist, $permission, true, $c->f->owner);
    }
    $before = sharedState($c);

    foreach (sharedWrites($c, 'receptionist') as $what => $send) {
        expect($send()->getStatusCode())->toBe(403, $what);
    }

    expect(sharedState($c))->toBe($before);
})->with(['dental', 'physiotherapy']);

test('a branch admin still uses the shared services and categories for their branch\'s work', function (string $product) {
    $c = sharedMasterClinic($product);
    $admin = fn () => ($c->as)('branch admin');
    $price = fn (int $branch) => $admin()->postJson(route('admin.catalog.prices.store'), ['target' => 'clinical_procedure_id', 'target_id' => $c->service->id, 'amount' => 900, 'branch_id' => $branch]);

    $price($c->f->branch->id)->assertCreated();
    $price($c->east->id)->assertForbidden();
    $admin()->get('/clinic/admin/catalog')->assertOk()->assertInertia(fn (Assert $page) => $page->where('can_price_clinic', false)->has('services'));

    $admin()->get(route('clinic.expenses.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('options.categories'));
    $category = ClinicExpenseCategory::query()->withoutGlobalScopes()->where('clinic_id', $c->f->clinic->id)->firstOrFail();
    $expense = ['title' => 'Soap', 'amount' => 250, 'spent_on' => '2026-10-15', 'category_id' => $category->id];
    $admin()->post(route('clinic.expenses.store'), [...$expense, 'branch_id' => $c->f->branch->id])->assertSessionHasNoErrors()->assertRedirect();

    expect(ClinicExpense::query()->withoutGlobalScopes()->where('clinic_id', $c->f->clinic->id)->pluck('branch_id')->all())->toBe([$c->f->branch->id]);
})->with(['dental', 'physiotherapy']);

/** An expense and a repeating one for a branch, or for the whole clinic when the branch is null. */
function expenseWrites(object $c, string $role, ?int $branch): array
{
    $category = ClinicExpenseCategory::query()->withoutGlobalScopes()->firstOrCreate(['clinic_id' => $c->f->clinic->id, 'name' => 'Rent'])->id;
    $row = ['title' => 'Soap', 'amount' => 250, 'category_id' => $category, 'branch_id' => $branch];

    return [
        'expense' => fn () => ($c->as)($role)->post(route('clinic.expenses.store'), [...$row, 'spent_on' => '2026-10-15']),
        'repeating expense' => fn () => ($c->as)($role)->post(route('clinic.expenses.recurring.store'), [...$row, 'frequency' => 'monthly', 'next_due_on' => '2026-11-01']),
    ];
}

/** @return list<list<?int>> branches of the expenses, then of the repeating ones */
function expenseBranches(object $c): array
{
    return [
        ClinicExpense::query()->withoutGlobalScopes()->where('clinic_id', $c->f->clinic->id)->orderBy('id')->pluck('branch_id')->all(),
        ClinicRecurringExpense::query()->withoutGlobalScopes()->where('clinic_id', $c->f->clinic->id)->orderBy('id')->pluck('branch_id')->all(),
    ];
}

test('a branch admin records expenses for their own branch only', function (string $product) {
    $c = sharedMasterClinic($product);

    foreach (['another branch' => $c->east->id, 'the whole clinic' => null] as $where => $branch) {
        foreach (expenseWrites($c, 'branch admin', $branch) as $what => $send) {
            expect($send()->getStatusCode())->toBe(403, "{$what} for {$where}");
        }
    }
    expect(expenseBranches($c))->toBe([[], []]);

    foreach (expenseWrites($c, 'branch admin', $c->f->branch->id) as $send) {
        $send()->assertSessionHasNoErrors()->assertRedirect();
    }
    expect(expenseBranches($c))->toBe([[$c->f->branch->id], [$c->f->branch->id]]);
})->with(['dental', 'physiotherapy']);

test('the owner and an all-branch member record expenses anywhere', function (string $product, string $role) {
    $c = sharedMasterClinic($product);

    foreach ([$c->f->branch->id, $c->east->id, null] as $branch) {
        foreach (expenseWrites($c, $role, $branch) as $send) {
            $send()->assertSessionHasNoErrors()->assertRedirect();
        }
    }

    expect(expenseBranches($c))->toBe([[$c->f->branch->id, $c->east->id, null], [$c->f->branch->id, $c->east->id, null]]);
})->with(['dental', 'physiotherapy'])->with(['owner', 'all branches']);

test('the desk, the doctor and billing staff record no expense', function (string $product, string $role) {
    $c = sharedMasterClinic($product);

    foreach (expenseWrites($c, $role, $c->f->branch->id) as $send) {
        expect($send()->getStatusCode())->toBe(403);
    }

    expect(expenseBranches($c))->toBe([[], []]);
})->with(['dental', 'physiotherapy'])->with(['receptionist', 'doctor', 'billing']);

test('a branch admin neither sees nor pauses another branch\'s repeating expense', function (string $product) {
    $c = sharedMasterClinic($product);
    foreach ([$c->f->branch->id, $c->east->id, null] as $branch) {
        expenseWrites($c, 'owner', $branch)['repeating expense']();
    }
    [$own, $other, $clinicWide] = ClinicRecurringExpense::query()->withoutGlobalScopes()->orderBy('id')->get()->all();
    $pause = fn (ClinicRecurringExpense $r) => ($c->as)('branch admin')->post(route('clinic.expenses.recurring.active', $r->id), ['active' => false]);

    ($c->as)('branch admin')->get(route('clinic.expenses.index'))->assertInertia(fn (Assert $page) => $page->has('recurring', 1)->where('recurring.0.id', $own->id));
    $pause($other)->assertForbidden();
    $pause($clinicWide)->assertForbidden();
    $pause($own)->assertRedirect();

    expect([$own->fresh()->is_active, $other->fresh()->is_active, $clinicWide->fresh()->is_active])->toBe([false, true, true]);
})->with(['dental', 'physiotherapy']);

/**
 * A clinic admin with the given reach: `$flag` is All-Branch Access, `$placed` the
 * branches they work at and hold the role at (the staff record's branches).
 *
 * @param  list<Branch>  $placed
 * @return array{0: User, 1: array<string, int>}
 */
function expenseMember(object $c, bool $flag, array $placed): array
{
    [$user, $session] = $c->f->memberWithRole(ClinicRole::ClinicAdmin);
    ClinicEmployee::create(['clinic_id' => $c->f->clinic->id, 'user_id' => $user->id, 'name' => 'Member '.$user->id, 'email' => "m{$user->id}@example.com", 'status' => 'active']);
    $membership = ClinicMembership::query()->where('user_id', $user->id)->sole();
    $membership->update(['has_all_branches_access' => $flag]);
    $membership->assignedBranches()->sync(collect($placed)->pluck('id')->all());
    app(ClinicRoleAssignmentService::class)->syncRoles($user, [ClinicRole::ClinicAdmin->value], $placed);

    return [$user, $session];
}

/** Which of branch one, branch two and the whole clinic this member may record and repeat an expense for. */
function expenseReach(object $c, User $user, array $session): array
{
    $category = ClinicExpenseCategory::query()->withoutGlobalScopes()->firstOrCreate(['clinic_id' => $c->f->clinic->id, 'name' => 'Rent'])->id;
    $reach = [];
    foreach (['one' => $c->f->branch->id, 'two' => $c->east->id, 'whole clinic' => null] as $where => $branch) {
        $row = ['title' => 'Soap', 'amount' => 250, 'category_id' => $category, 'branch_id' => $branch];
        $reach[$where] = [
            test()->actingAs($user)->withSession($session)->post(route('clinic.expenses.store'), [...$row, 'spent_on' => '2026-10-15'])->getStatusCode() !== 403,
            test()->actingAs($user)->withSession($session)->post(route('clinic.expenses.recurring.store'), [...$row, 'frequency' => 'monthly', 'next_due_on' => '2026-11-01'])->getStatusCode() !== 403,
        ];
    }

    return $reach;
}

test('all-branch access is the flag plus the expense permission where the expense is, never one assignment', function (string $product) {
    $c = sharedMasterClinic($product);
    $both = [$c->f->branch, $c->east];

    $everywhere = expenseMember($c, true, $both);
    $flaggedOneBranch = expenseMember($c, true, [$c->f->branch]);
    $twoBranchesNoFlag = expenseMember($c, false, $both);
    $oneBranch = expenseMember($c, false, [$c->f->branch]);

    expect(expenseReach($c, ...$everywhere))->toBe(['one' => [true, true], 'two' => [true, true], 'whole clinic' => [true, true]])
        ->and(expenseReach($c, ...$flaggedOneBranch))->toBe(['one' => [true, true], 'two' => [false, false], 'whole clinic' => [false, false]])
        ->and(expenseReach($c, ...$twoBranchesNoFlag))->toBe(['one' => [true, true], 'two' => [true, true], 'whole clinic' => [false, false]])
        ->and(expenseReach($c, ...$oneBranch))->toBe(['one' => [true, true], 'two' => [false, false], 'whole clinic' => [false, false]]);
})->with(['dental', 'physiotherapy']);

test('an all-branch member pauses and resumes a repeating expense at any branch they hold the permission at', function (string $product) {
    $c = sharedMasterClinic($product);
    foreach ([$c->f->branch->id, $c->east->id, null] as $branch) {
        expenseWrites($c, 'owner', $branch)['repeating expense']();
    }
    [$user, $session] = expenseMember($c, true, [$c->f->branch, $c->east]);
    [$limitedUser, $limitedSession] = expenseMember($c, false, [$c->f->branch]);

    foreach (ClinicRecurringExpense::query()->withoutGlobalScopes()->orderBy('id')->get() as $recurring) {
        foreach ([false, true] as $active) {
            test()->actingAs($user)->withSession($session)->post(route('clinic.expenses.recurring.active', $recurring->id), ['active' => $active])->assertRedirect();
            expect($recurring->fresh()->is_active)->toBe($active);
        }
    }

    $eastOnly = ClinicRecurringExpense::query()->withoutGlobalScopes()->where('branch_id', $c->east->id)->sole();
    test()->actingAs($limitedUser)->withSession($limitedSession)->post(route('clinic.expenses.recurring.active', $eastOnly->id), ['active' => false])->assertForbidden();
    expect($eastOnly->fresh()->is_active)->toBeTrue();
})->with(['dental', 'physiotherapy']);
