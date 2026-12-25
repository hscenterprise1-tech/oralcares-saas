<?php

use App\BranchStatus;
use App\ClinicMembershipStatus;
use App\ClinicPermission;
use App\ClinicRole;
use App\Models\AttachedDocument;
use App\Models\Branch;
use App\Models\ClinicalEncounter;
use App\Models\ClinicEmployee;
use App\Models\ClinicExpense;
use App\Models\ClinicMembership;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\DeletionRequest;
use App\Models\Notification;
use App\Models\PatientBillingPayment;
use App\Models\PatientCoverage;
use App\Models\PatientFamilyLink;
use App\Models\PatientToothStatusHistory;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Services\BillingService;
use App\Services\ClinicContext;
use App\Services\Patient\PatientBranchActivityRecorder;
use App\Services\Staff\ClinicCustomAccess;
use App\Services\Staff\ClinicRolePermissions;
use App\UserType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\ReceptionFixture;

/*
 * The four blockers and three policy decisions of the 16 December permission audit.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('dashboard-blockers');
    $this->plan = function (array $modules): void {
        CompanySubscription::query()->where('clinic_id', $this->f->clinic->id)->delete();
        $plan = CompanyPlan::factory()->create();
        $plan->features()->sync(collect($modules)->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
        CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'company_plan_id' => $plan->id]);
    };
    ($this->plan)(['patients', 'appointments', 'billing', 'inventory', 'xray']);

    $this->as = function (array $member) {
        app()->forgetScopedInstances();
        foreach (app('router')->getRoutes() as $route) {
            $route->flushController();
        }

        return $this->actingAs($member[0]->fresh())->withSession($member[1]);
    };
    $this->owner = [$this->f->owner, $this->f->session];
    $this->standard = fn (ClinicRole $role): array => $this->f->memberWithRole($role);
    /** A doctor with their own practitioner record. */
    $this->doctor = function (string $name): array {
        [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);

        return ['login' => [$user, $session], 'employee' => $this->f->doctor($name, $user)];
    };
    /** A login holding one custom role: a template, or exactly these permissions. */
    $this->custom = function (?string $template, array $permissions = []): array {
        $user = User::factory()->create(['user_type' => UserType::ClinicUser]);
        $membership = ClinicMembership::factory()->create(['clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'has_all_branches_access' => true, 'status' => ClinicMembershipStatus::Active]);
        ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'name' => 'Custom', 'email' => $user->email, 'status' => 'active']);
        $access = app(ClinicCustomAccess::class);
        $role = $access->create($this->f->clinic, 'Blocker '.$user->id, $template, $this->f->owner);
        foreach ($permissions as $permission) {
            $access->setPermission($role, ClinicPermission::from($permission), true, $this->f->owner);
        }
        $access->assign($membership, [$role->id], $this->f->owner);

        return [$user, [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $this->f->branch->id]];
    };
    /** Limits a login to the main branch. */
    $this->mainOnly = function (array $member): array {
        $membership = ClinicMembership::query()->findOrFail($member[1][ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID]);
        $membership->update(['has_all_branches_access' => false]);
        $membership->assignBranch($this->f->branch);

        return $member;
    };

    $this->mine = ($this->doctor)('Dr. Treating');
    $this->other = ($this->doctor)('Dr. Unrelated');
    $this->patient = $this->f->patient('Qzsecret', 'Alpha', ['current_practitioner_id' => $this->mine['employee']->id, 'phone' => '9811100001']);
    $base = ['organization_id' => $this->f->clinic->organization_id, 'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id];
    $this->bill = app(BillingService::class)->createBill($this->f->clinic, $this->patient, $this->f->branch, [['description' => 'Crown', 'quantity' => 1, 'unit_price' => 7777]]);
    $this->encounter = ClinicalEncounter::factory()->create($base + ['patient_id' => $this->patient->id, 'doctor_id' => $this->mine['employee']->id, 'status' => 'completed', 'finalized_at' => now()]);
    $this->tooth = PatientToothStatusHistory::query()->forceCreate(['clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'tooth_number' => 36, 'status' => 'caries']);
    $document = fn (string $type, string $name) => AttachedDocument::query()->forceCreate(['clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'file_name' => $name, 'file_path' => "a/{$name}", 'file_size_bytes' => 5, 'document_type' => $type, 'uploaded_by' => $this->f->owner->id]);
    $this->xray = $document('xray', 'Qzsecret-opg.png');
    $this->letter = $document('id_proof', 'Qzsecret-aadhaar.pdf');

    $this->ask = function (array $member, string $action, int $target, array $payload = []) {
        session()->flush();

        return ($this->as)($member)->post('/clinic/approvals', ['action' => $action, 'target_id' => $target, 'reason' => 'Recorded against the wrong patient', 'payload' => $payload]);
    };
    $this->nothingTold = function ($response): void {
        $response->assertSessionHasErrors(['governance' => 'That record was not found.']);
        expect(json_encode(session()->all()))->not->toContain('Qzsecret')->not->toContain('7,777')->not->toContain('Tooth 36');
        expect(DeletionRequest::query()->count())->toBe(0);
    };
    /** Every action id a dashboard shows this login, widgets included. */
    $this->dashboard = function (array $member): array {
        $result = [];
        ($this->as)($member)->get('/clinic/dashboard')->assertOk()->assertInertia(function (Assert $page) use (&$result) {
            $props = $page->toArray()['props'];
            $result = ['actions' => $props['actions'], 'widgets' => []];
            $page->loadDeferredProps(function (Assert $reload) use (&$result) {
                $result['widgets'] = $reload->toArray()['props']['widgets'];
            });
        });
        $result['ids'] = [...array_keys($result['actions']), ...array_keys($result['widgets'])];

        return $result;
    };
});

/* -------------------------------------------------------------- B1 approvals */

test('B1: an unrelated doctor learns nothing from any record id, and nothing is created', function (string $action, string $target) {
    ($this->nothingTold)(($this->ask)($this->other['login'], $action, $this->{$target}->id));
})->with([
    'bill' => ['bill.void', 'bill'],
    'consultation' => ['encounter.void', 'encounter'],
    'tooth finding' => ['tooth_entry.void', 'tooth'],
    'x-ray' => ['document.remove', 'xray'],
    'document' => ['document.remove', 'letter'],
]);

test('B1: the treating doctor still asks, and an id that does not exist answers the same way', function () {
    ($this->ask)($this->mine['login'], 'bill.void', $this->bill->id)->assertSessionHas('success');
    expect(DeletionRequest::query()->count())->toBe(1);

    ($this->ask)($this->other['login'], 'bill.void', 999999)->assertSessionHasErrors(['governance' => 'That record was not found.']);
});

test('B1: another branch\'s patient is not named to a branch-limited member, nor to a custom role without the record', function () {
    $north = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'North', 'status' => BranchStatus::Active]);
    DB::table('patient_branch_activity')->where('patient_id', $this->patient->id)->delete();
    app(PatientBranchActivityRecorder::class)->record($this->f->clinic->id, $this->patient->id, $north->id, now(), 'registration');
    $desk = ($this->mainOnly)(($this->standard)(ClinicRole::Receptionist));

    foreach (['bill.void' => $this->bill->id, 'document.remove' => $this->letter->id, 'patient.delete' => $this->patient->id] as $action => $target) {
        ($this->nothingTold)(($this->ask)($desk, $action, $target));
    }
});

test('B1: an X-ray operator may name an image, never another of the patient\'s documents', function () {
    $operator = ($this->custom)('X-Ray Operator');

    ($this->nothingTold)(($this->ask)($operator, 'document.remove', $this->letter->id));
    ($this->ask)($operator, 'document.remove', $this->xray->id)->assertSessionHas('success');
});

test('B1: a merge cannot be used to name the patient to keep', function () {
    $desk = ($this->mainOnly)(($this->standard)(ClinicRole::Receptionist));
    $north = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'North', 'status' => BranchStatus::Active]);
    $duplicate = $this->f->patient('Visible', 'Here');
    $hidden = $this->f->patient('Qzsecret', 'Northern');
    DB::table('patient_branch_activity')->where('patient_id', $hidden->id)->delete();
    app(PatientBranchActivityRecorder::class)->record($this->f->clinic->id, $hidden->id, $north->id, now(), 'registration');

    ($this->nothingTold)(($this->ask)($desk, 'patient.merge', $duplicate->id, ['survivor_patient_id' => $hidden->id]));
});

test('B1: a request made under cover keeps no patient details once the cover ends', function () {
    $cover = PatientCoverage::query()->create([
        'clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'original_doctor_id' => $this->mine['employee']->id, 'covering_doctor_id' => $this->other['employee']->id,
        'starts_at' => now()->subHour(), 'expires_at' => now()->addDay(), 'reason' => 'Away', 'permissions' => ['notes'], 'status' => PatientCoverage::ACTIVE, 'created_by' => $this->f->owner->id,
    ]);
    ($this->ask)($this->other['login'], 'tooth_entry.void', $this->tooth->id)->assertSessionHas('success');

    $this->travelTo(CarbonImmutable::parse('2026-10-18 10:00', 'Asia/Kolkata'));
    ($this->as)($this->other['login'])->get('/clinic/approvals')->assertInertia(fn (Assert $page) => $page
        ->where('requests.data.0.patient', null)
        ->where('requests.data.0.target', 'A record you can no longer open'));
    expect($cover->fresh())->not->toBeNull();
});

/* -------------------------------------------------- B2 payment WhatsApp messages */

test('B2: only someone who may open the patient and take payments reads or resends a payment\'s messages, and a resend is logged', function () {
    $payment = PatientBillingPayment::query()->forceCreate(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_billing_id' => $this->bill->id, 'payment_method' => 'cash', 'amount' => 100, 'status' => 'success', 'paid_at' => now()]);
    Notification::query()->withoutGlobalScopes()->where('clinic_id', $this->f->clinic->id)->where('event_key', "payment:{$payment->id}")->delete();
    Notification::query()->forceCreate(['clinic_id' => $this->f->clinic->id, 'recipient_type' => 'patient', 'recipient_id' => $this->patient->id, 'event_key' => "payment:{$payment->id}", 'channel' => 'whatsapp', 'status' => 'failed', 'failed_reason' => '+919811100001 is not on WhatsApp']);
    $url = "/clinic/billing/payments/{$payment->id}/messages";
    $refused = function (array $member) use ($url): void {
        $read = ($this->as)($member)->getJson($url)->assertForbidden();
        expect($read->getContent())->not->toContain('9811100001')->not->toContain('messages":[');
        ($this->as)($member)->postJson("{$url}/retry")->assertForbidden();
    };

    $refused($this->other['login']);
    $refused(($this->custom)(null, ['leave.request']));
    $refused(($this->custom)(null, ['patient.view', 'billing.view']));
    expect(SecurityAuditLog::query()->where('event', 'payment.messages_resent')->count())->toBe(0);

    ($this->as)($this->mine['login'])->getJson($url)->assertOk()->assertJsonPath('messages.0.state', 'failed');
    ($this->as)($this->mine['login'])->postJson("{$url}/retry")->assertOk();
    expect(SecurityAuditLog::query()->where('event', 'payment.messages_resent')->sole()->context)->toMatchArray(['payment_id' => $payment->id]);

    // Another clinic's owner does not find it at all.
    $elsewhere = ReceptionFixture::make('elsewhere-messages');
    ($this->as)([$elsewhere->owner, $elsewhere->session])->getJson($url)->assertNotFound();
});

/* ------------------------------------------- B3 plan entitlement, B4 dead links */

test('B3: X-ray and stock cards follow the clinic\'s plan as well as the permission, at once', function () {
    $operator = ($this->custom)('X-Ray Operator');
    $keeper = ($this->custom)('Inventory Manager');
    $imaging = ['upload_imaging', 'imaging_gallery', 'imaging_pending', 'imaging_queue', 'recent_imaging'];
    $stock = ['stock', 'purchase_orders', 'stock_stats', 'stock_short'];

    expect(($this->dashboard)($operator)['ids'])->toContain(...$imaging);
    expect(($this->dashboard)($keeper)['ids'])->toContain(...$stock);

    ($this->plan)(['patients', 'appointments', 'billing']);
    expect(array_intersect(($this->dashboard)($operator)['ids'], $imaging))->toBe([])
        ->and(array_intersect(($this->dashboard)($this->owner)['ids'], [...$imaging, ...$stock]))->toBe([])
        ->and(array_intersect(($this->dashboard)($keeper)['ids'], $stock))->toBe([]);
    ($this->as)($operator)->get('/clinic/imaging')->assertForbidden();

    // The plan alone gives nothing: the permission is still asked.
    ($this->plan)(['patients', 'appointments', 'billing', 'inventory', 'xray']);
    expect(array_intersect(($this->dashboard)(($this->standard)(ClinicRole::Receptionist))['ids'], $imaging))->toBe([]);
});

test('B3 and B4: every link a dashboard offers opens for whoever is shown it', function (array $modules) {
    ($this->plan)($modules);
    $logins = [
        'owner' => $this->owner, 'admin' => ($this->standard)(ClinicRole::ClinicAdmin), 'doctor' => $this->mine['login'],
        'reception' => ($this->standard)(ClinicRole::Receptionist), 'billing' => ($this->standard)(ClinicRole::BillingStaff),
        'accountant' => ($this->custom)('Accountant'), 'xray' => ($this->custom)('X-Ray Operator'), 'inventory' => ($this->custom)('Inventory Manager'), 'hr' => ($this->custom)('HR & Payroll'),
    ];
    $dead = [];
    $checked = 0;
    foreach ($logins as $name => $member) {
        $dashboard = ($this->dashboard)($member);
        $links = [];
        array_walk_recursive($dashboard, function ($value, $key) use (&$links) {
            // Addresses a card opens; the target and save addresses are forms' and are not visited.
            if (is_string($value) && str_starts_with($value, '/clinic/') && $key !== 'save_href') {
                $links[$value] = true;
            }
        });
        foreach (array_keys($links) as $url) {
            $checked++;
            $status = ($this->as)($member)->get($url)->getStatusCode();
            if (! in_array($status, [200, 302], true)) {
                $dead[] = "{$name} {$url} {$status}";
            }
        }
    }

    expect($dead)->toBe([])->and($checked)->toBeGreaterThan(20);
})->with([
    'every module' => [['patients', 'appointments', 'billing', 'inventory', 'xray']],
    'no x-ray or stock' => [['patients', 'appointments', 'billing']],
]);

/* ---------------------------------------------------------------- D1 family */

test('D1: a relative outside the viewer\'s scope is a relation only; what they owe needs billing', function () {
    $relative = $this->f->patient('Qzrelative', 'Northern', ['current_practitioner_id' => $this->other['employee']->id]);
    app(BillingService::class)->createBill($this->f->clinic, $relative, $this->f->branch, [['description' => 'Filling', 'quantity' => 1, 'unit_price' => 4321]]);
    PatientFamilyLink::query()->create(['clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'relative_patient_id' => $relative->id, 'relation' => 'spouse', 'created_by' => $this->f->owner->id]);
    $family = function (array $member): array {
        $members = [];
        ($this->as)($member)->get("/clinic/patients/{$this->patient->id}")->assertOk()->assertInertia(function (Assert $page) use (&$members) {
            $members = $page->toArray()['props']['overview']['family']['members'];
        });

        return $members[0];
    };

    // The treating doctor of one is not the doctor of the other.
    expect($family($this->mine['login']))->toMatchArray(['name' => null, 'uhid' => null, 'patient_id' => null, 'url' => null, 'due' => null])
        ->and($family($this->mine['login'])['relation'])->not->toBeEmpty();
    // Reception may open both, and sees the amount because it handles the bills.
    $desk = ($this->standard)(ClinicRole::Receptionist);
    expect($family($desk))->toMatchArray(['name' => 'Qzrelative Northern', 'due' => 4321.0]);
    // Without the billing permission the name stays and the amount goes.
    app(ClinicRolePermissions::class)->set($this->f->clinic, ClinicRole::Receptionist, ClinicPermission::BillingView, false, $this->f->owner);
    expect($family($desk))->toMatchArray(['name' => 'Qzrelative Northern', 'due' => null]);
    // At another branch only, the relative is not named to someone limited to this one.
    $north = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'North', 'status' => BranchStatus::Active]);
    DB::table('patient_branch_activity')->where('patient_id', $relative->id)->delete();
    app(PatientBranchActivityRecorder::class)->record($this->f->clinic->id, $relative->id, $north->id, now(), 'registration');
    expect($family(($this->mainOnly)($desk)))->toMatchArray(['name' => null, 'due' => null]);
});

/* --------------------------------------------------------------- D2 money */

test('D2: no clinic administrator holds a money permission until the owner gives it', function () {
    expect(array_intersect(ClinicPermission::defaultRolePermissions()['Admin'], ClinicPermission::money()))->toBe([]);

    $admin = ($this->standard)(ClinicRole::ClinicAdmin);
    foreach (['/clinic/billing', '/clinic/billing/outstanding', '/clinic/billing/summary', '/clinic/expenses', '/clinic/payroll', "/clinic/billing/bills/{$this->bill->id}", "/clinic/billing/bills/{$this->bill->id}/print"] as $url) {
        ($this->as)($admin)->get($url)->assertForbidden();
    }
    ($this->as)($admin)->post("/clinic/billing/bills/{$this->bill->id}/payments", ['amount' => 10, 'method' => 'cash'])->assertForbidden();
    foreach (['finance_revenue', 'finance_outstanding', 'finance_profit', 'expenses', 'staff_payroll'] as $report) {
        ($this->as)($admin)->get("/clinic/reports/file?report={$report}&format=excel")->assertNotFound();
    }
});

test('D2: each money permission opens its own page or report and nothing else, and closes again', function () {
    $admin = ($this->standard)(ClinicRole::ClinicAdmin);
    $set = fn (ClinicPermission $permission, bool $granted) => app(ClinicRolePermissions::class)->set($this->f->clinic, ClinicRole::ClinicAdmin, $permission, $granted, $this->f->owner);
    $opens = fn (string $url): int => ($this->as)($admin)->get($url)->getStatusCode();
    $report = fn (string $key): int => $opens("/clinic/reports/file?report={$key}&format=excel");

    $set(ClinicPermission::BillingView, true);
    expect([$opens('/clinic/billing'), $opens('/clinic/billing?view=collections'), $report('finance_outstanding'), $opens('/clinic/expenses'), $opens('/clinic/payroll')])->toBe([200, 403, 404, 403, 403]);

    $set(ClinicPermission::FinancialReports, true);
    expect([$report('finance_outstanding'), $report('finance_revenue'), $report('expenses'), $report('finance_profit')])->toBe([200, 404, 404, 404]);

    $set(ClinicPermission::CollectionsView, true);
    expect([$opens('/clinic/billing?view=collections'), $report('finance_revenue'), $opens('/clinic/billing/summary')])->toBe([200, 200, 200]);

    $set(ClinicPermission::ExpenseView, true);
    expect([$opens('/clinic/expenses'), $report('expenses'), $report('finance_profit'), $report('staff_payroll')])->toBe([200, 200, 404, 404]);
    // Seeing expenses is not recording them.
    ($this->as)($admin)->post('/clinic/expenses', ['title' => 'Gloves', 'amount' => 10])->assertForbidden();

    $set(ClinicPermission::PayrollView, true);
    expect([$opens('/clinic/payroll'), $report('staff_payroll'), $report('finance_profit')])->toBe([200, 200, 404]);

    $set(ClinicPermission::ProfitView, true);
    expect($report('finance_profit'))->toBe(200);

    $set(ClinicPermission::ProfitView, false);
    $set(ClinicPermission::FinancialReports, false);
    expect([$report('finance_profit'), $report('finance_revenue'), $report('expenses'), $report('staff_payroll')])->toBe([404, 404, 404, 404]);
});

test('D2: recording expenses includes seeing them, and custom roles are granted and revoked the same way', function () {
    $member = ($this->custom)(null, ['expense.manage']);
    ($this->as)($member)->get('/clinic/expenses')->assertOk();

    $viewer = ($this->custom)(null, ['expense.view']);
    ($this->as)($viewer)->get('/clinic/expenses')->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.manage', false));
});

test('D2: the upgrade takes money from the administrator role only and keeps what others already saw, and reverses', function () {
    setPermissionsTeamId(null);
    ($this->standard)(ClinicRole::ClinicAdmin);
    $admin = Role::query()->where('name', 'Clinic Admin')->whereNull('branch_id')->firstOrFail();
    foreach (['billing.view', 'payroll.view', 'patient.view'] as $name) {
        $admin->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
    }
    $access = app(ClinicCustomAccess::class);
    $old = $access->create($this->f->clinic, 'Old accounts', null, $this->f->owner);
    foreach (['billing.view', 'reports.view', 'expense.manage', 'payroll.view'] as $name) {
        $access->setPermission($old, ClinicPermission::from($name), true, $this->f->owner);
    }
    $migration = require database_path('migrations/2026_12_16_120000_separate_money_permissions.php');

    $migration->up();
    $migration->up();
    expect($admin->fresh()->permissions()->pluck('name')->intersect(ClinicPermission::money())->all())->toBe([])
        ->and($admin->fresh()->permissions()->pluck('name')->all())->toContain('patient.view')
        ->and(DB::table('clinic_custom_role_permissions')->where('clinic_custom_role_id', $old->id)->pluck('permission')->all())
        ->toContain('collections.view', 'expense.view', 'reports.financial', 'profit.view', 'billing.view');

    $migration->down();
    expect($admin->fresh()->permissions()->pluck('name')->all())->toContain('billing.view', 'payroll.view')
        ->and(Permission::query()->where('name', 'profit.view')->exists())->toBeFalse();
});

test('D2: amounts inside patient messages and settings are for those who may see billing', function () {
    ($this->as)($this->owner)->post("/clinic/billing/bills/{$this->bill->id}/payments", ['amount' => 333, 'method' => 'cash'])->assertSessionHasNoErrors();
    $admin = ($this->standard)(ClinicRole::ClinicAdmin);
    $read = fn (): string => ($this->as)($admin)->getJson("/clinic/patients/{$this->patient->id}/360/communications")->assertOk()->getContent();

    expect($read())->not->toContain('333.00')->not->toContain('7,777');
    expect(($this->as)($admin)->get('/clinic/messages?view=waiting')->getContent().($this->as)($admin)->get('/clinic/messages?view=failed')->getContent())->not->toContain('7,777.00');

    app(ClinicRolePermissions::class)->set($this->f->clinic, ClinicRole::ClinicAdmin, ClinicPermission::BillingView, true, $this->f->owner);
    expect($read())->toContain('7,777');
});

test('D2: whoever the owner lets decide expenses counts as another approver, so the owner cannot approve their own', function () {
    ($this->custom)(null, ['expense.view', 'expense.approve']);
    $category = DB::table('clinic_expense_categories')->insertGetId(['clinic_id' => $this->f->clinic->id, 'name' => 'Supplies', 'created_at' => now(), 'updated_at' => now()]);
    $expense = ClinicExpense::query()->withoutGlobalScopes()->create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'category_id' => $category, 'title' => 'Chairs', 'amount' => 6000, 'spent_on' => '2026-10-15', 'status' => ClinicExpense::PENDING, 'created_by' => $this->f->owner->id]);

    ($this->as)([$this->f->owner, withOwnerMode($this->f->session)])->post("/clinic/expenses/{$expense->id}/approve", ['sole_owner_direct' => true])->assertForbidden();
    expect($expense->fresh()->status)->toBe(ClinicExpense::PENDING);
});
