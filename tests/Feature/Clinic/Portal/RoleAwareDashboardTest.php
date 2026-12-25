<?php

use App\BranchStatus;
use App\ClinicPermission;
use App\ClinicRole;
use App\LabCaseStatus;
use App\Models\Branch;
use App\Models\ClinicEmployee;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\LabOrder;
use App\Models\OnboardingProgress;
use App\Models\Patient;
use App\Models\PatientFollowUp;
use App\Models\PractitionerSchedule;
use App\Services\ClinicContext;
use App\Services\ClinicRoleAssignmentService;
use App\Services\Staff\ClinicRolePermissions;
use App\Services\Treatment\PatientTreatments;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\TreatmentFixture;

/**
 * The Clinic Portal foundation: one home per job, no separate staff
 * dashboard. Whoever runs the clinic lands on the Command Center, reception on
 * the Front Desk (its one dashboard), billing staff on Billing and
 * practitioners on the Calendar. One sidebar is built from the same rules,
 * with one destination per area; what a user may not see is never sent.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-12 10:00', 'Asia/Kolkata'));
    $this->t = TreatmentFixture::make();
    $this->f = $this->t->f;
    giveAdminMoney($this->f->clinic, $this->f->owner);
    $this->as = fn (array $member) => $this->actingAs($member[0])->withSession($member[1]);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $this->member = function (ClinicRole $role, ?string $name = null): array {
        $member = $this->f->memberWithRole($role);
        ClinicEmployee::query()->withoutGlobalScopes()->firstOrCreate(
            ['clinic_id' => $this->f->clinic->id, 'user_id' => $member[0]->id],
            ['name' => $name ?? $role->value, 'email' => $member[0]->email, 'status' => 'active'],
        );

        return $member;
    };
    $this->doctorMember = function (): array {
        $member = $this->f->memberWithRole(ClinicRole::Doctor);
        $this->doctor = $this->f->doctor('Dr. Dashboard', $member[0]);

        return $member;
    };
    /**
     * A page the member opens (by default the one every member may open), as its component, navigation keys and props.
     *
     * @return array{component: string, nav: list<string>, props: array<string, mixed>}
     */
    $this->page = function ($as, string $url = '/clinic/notifications'): array {
        $result = [];
        $as->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$result) {
            $props = $page->toArray()['props'];
            $result = [
                'component' => $page->toArray()['component'],
                'nav' => array_column($props['clinic']['navigation'], 'key'),
                'props' => $props,
            ];
        });

        return $result;
    };
    $this->revokeBilling = function (ClinicRole $role) {
        setPermissionsTeamId(null);
        Role::findByName($role->value, 'web')->revokePermissionTo([ClinicPermission::BillingView->value, ClinicPermission::PaymentCollect->value]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    };
});

test('everyone signs in at their one home: their own dashboard', function (?ClinicRole $role, string $route, string $component) {
    $member = match ($role) {
        null => [$this->f->owner, $this->f->session],
        ClinicRole::Doctor => ($this->doctorMember)(),
        default => ($this->member)($role),
    };

    ($this->as)($member)->get(route('dashboard'))->assertRedirect(route($route));
    $home = ($this->page)(($this->as)($member), route($route, absolute: false));
    expect($home['component'])->toBe($component)
        ->and($home['props']['portalLinks']['dashboard'])->toBe('/clinic/dashboard-redirect');
})->with([
    'owner' => [null, 'clinic.dashboard', 'ClinicPortal/Dashboard/Index'],
    'administrator' => [ClinicRole::ClinicAdmin, 'clinic.dashboard', 'ClinicPortal/Dashboard/Index'],
    'reception' => [ClinicRole::Receptionist, 'clinic.dashboard', 'ClinicPortal/Dashboard/Index'],
    // A doctor's one dashboard is their day.
    'doctor' => [ClinicRole::Doctor, 'clinic.consultations.index', 'ClinicPortal/Today/Index'],
    'billing' => [ClinicRole::BillingStaff, 'clinic.dashboard', 'ClinicPortal/Dashboard/Index'],
]);

test('reception without billing rights: front office only — no Billing in the sidebar, and Billing closed', function () {
    $reception = ($this->member)(ClinicRole::Receptionist);
    ($this->revokeBilling)(ClinicRole::Receptionist);
    $reception[0]->unsetRelation('roles')->unsetRelation('permissions');
    $page = ($this->page)(($this->as)($reception));

    // Reception has its own Dashboard, with the Front Desk queue beside it.
    expect($page['nav'])->toBe(['dashboard', 'appointments', 'patients', 'front_desk', 'visits', 'follow_ups', 'lab', 'messages', 'notifications', 'support', 'attendance', 'leave', 'tasks', 'documents'])
        ->and(collect($page['props']['clinic']['navigation'])->firstWhere('key', 'dashboard')['href'])->toBe('/clinic/dashboard');

    ($this->as)($reception)->get('/clinic/billing')->assertForbidden();
});

test('reception granted billing keeps its own dashboard, with Billing in the sidebar', function () {
    $reception = ($this->member)(ClinicRole::Receptionist);
    // The ledger is a default Reception right since 2026-11-05 (full billing at the desk).
    expect(ClinicRole::Receptionist->permissions())->toContain(ClinicPermission::BillingView->value);
    setPermissionsTeamId(null);
    Role::findByName(ClinicRole::Receptionist->value, 'web')->givePermissionTo(Permission::firstOrCreate(['name' => ClinicPermission::BillingView->value, 'guard_name' => 'web']));
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $reception[0]->unsetRelation('roles')->unsetRelation('permissions');

    $page = ($this->page)(($this->as)($reception));
    expect($page['nav'])->toBe(['dashboard', 'appointments', 'patients', 'front_desk', 'billing', 'visits', 'follow_ups', 'lab', 'treatment_plans', 'messages', 'notifications', 'support', 'attendance', 'leave', 'tasks', 'documents']);
    ($this->as)($reception)->get('/clinic/billing')->assertOk();
    ($this->as)($reception)->get('/clinic/dashboard')->assertOk();
});

test('a user holding several roles gets their union: every destination once', function () {
    ($this->doctorMember)(); // the Doctor role exists in this clinic
    $member = $this->f->memberWithRole(ClinicRole::Receptionist);
    app(ClinicRoleAssignmentService::class)->syncRoles($member[0], [ClinicRole::Receptionist->value, ClinicRole::Doctor->value], [$this->f->branch]);
    $this->f->doctor('Dr. Desk', $member[0]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $member[0]->unsetRelation('roles')->unsetRelation('permissions');

    $page = ($this->page)(($this->as)($member));
    // The desk reads the ledger, so holding both roles keeps Billing.
    expect($page['nav'])->toContain('dashboard', 'front_desk', 'billing', 'follow_ups')
        ->and($page['nav'])->toBe(array_values(array_unique($page['nav'])));
});

test('a doctor works from the Doctor Dashboard, with Appointments beside it: no billing, no intake', function () {
    $doctor = ($this->doctorMember)();
    $page = ($this->page)(($this->as)($doctor));

    // The doctor's one dashboard is My Day (no second Dashboard); a dentist has My Queue and no Lab entry; Reports is their own work.
    expect($page['nav'])->toBe(['today', 'appointments', 'patients', 'my_queue', 'reports', 'profile', 'visits', 'follow_ups', 'treatment_plans', 'notifications', 'support', 'attendance', 'leave', 'tasks', 'documents'])
        ->and(collect($page['props']['clinic']['navigation'])->firstWhere('key', 'dashboard'))->toBeNull()
        ->and(collect($page['props']['clinic']['navigation'])->firstWhere('key', 'today')['href'])->toBe('/clinic/consultations')
        ->and(collect($page['props']['clinic']['navigation'])->firstWhere('key', 'reports')['label'])->toBe('My reports');
    ($this->as)($doctor)->get('/clinic/dashboard')->assertOk();
    ($this->as)($doctor)->get('/clinic/billing')->assertForbidden();
    ($this->as)($doctor)->getJson('/clinic/reception/intake')->assertForbidden();
});

test('a dentist\'s sidebar holds exactly their seven destinations, and the dashboard lists pending work', function () {
    $doctor = ($this->doctorMember)();
    $navigation = collect(($this->page)(($this->as)($doctor))['props']['clinic']['navigation']);
    $sidebar = $navigation->filter(fn (array $item) => $item['sidebar_group'] !== null)->sortBy('sidebar_order');

    expect($sidebar->pluck('sidebar_label')->values()->all())->toBe(['My Day', 'My Patients', 'My Queue', 'Treatment Plans', 'Follow-ups', 'My Reports'])
        ->and($navigation->firstWhere('key', 'my_queue')['href'])->toBe('/clinic/consultations/queue')
        // Lab work belongs to the patient and the visit: no entry anywhere in the dentist's menu.
        ->and($navigation->pluck('key')->all())->not->toContain('lab');

    $dashboard = ($this->as)($doctor)->get('/clinic/consultations')->assertOk();
    $keys = collect($dashboard->viewData('page')['props']['pending_work'] ?? null)->pluck('key')->all();
    expect($keys)->toBe(['drafts', 'plans', 'xrays', 'prescriptions']);
});

test('what the owner gives the doctor role shows in the dentist\'s own menu, and goes when taken back', function () {
    $doctor = ($this->doctorMember)();
    $rights = app(ClinicRolePermissions::class);
    $sidebar = fn () => collect(($this->page)(($this->as)($doctor))['props']['clinic']['navigation'])
        ->filter(fn (array $item) => $item['sidebar_group'] !== null)->sortBy('sidebar_order')->pluck('sidebar_label')->values()->all();

    $rights->set($this->f->clinic, ClinicRole::Doctor, ClinicPermission::BillingView, true, $this->f->owner);
    expect($sidebar())->toBe(['My Day', 'My Patients', 'My Queue', 'Treatment Plans', 'Follow-ups', 'Billing', 'My Reports']);
    ($this->as)($doctor)->get('/clinic/billing')->assertOk();

    $rights->set($this->f->clinic, ClinicRole::Doctor, ClinicPermission::BillingView, false, $this->f->owner);
    expect($sidebar())->not->toContain('Billing');
    ($this->as)($doctor)->get('/clinic/billing')->assertForbidden();
});
test('a physiotherapist at the same clinic keeps the practitioner menu: no My Queue page of the dentist', function () {
    $member = ($this->doctorMember)();
    $this->doctor->practitionerProfile()->withoutGlobalScopes()->update(['specialty' => 'Physiotherapist']);

    $navigation = collect(($this->page)(($this->as)($member))['props']['clinic']['navigation']);
    $dashboard = ($this->as)($member)->get('/clinic/consultations')->assertOk()->viewData('page')['props'];

    expect($navigation->pluck('key')->all())->not->toContain('my_queue')
        // One dashboard for the role: the practitioner's day, with no second Dashboard beside it.
        ->and($navigation->firstWhere('key', 'dashboard'))->toBeNull()
        ->and($navigation->firstWhere('key', 'today'))->not->toBeNull()
        ->and($navigation->firstWhere('key', 'appointments')['sidebar_label'])->toBe('My schedule')
        ->and($dashboard['lab_pending'])->toBeNull()
        ->and($dashboard['links']['queue'])->toBeNull();
});

test('a dentist\'s phone dock holds their main pages; My profile is in the account menu and Stock stays searchable', function () {
    $plan = CompanyPlan::factory()->create();
    $plan->features()->sync(collect(['patients', 'appointments', 'billing', 'inventory'])->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
    CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'company_plan_id' => $plan->id]);
    $doctor = ($this->doctorMember)();

    $navigation = collect(($this->page)(($this->as)($doctor))['props']['clinic']['navigation']);
    $inDock = $navigation->filter(fn (array $item) => $item['section'] === 'main')->pluck('key')->all();

    expect($navigation->firstWhere('key', 'profile'))->toMatchArray(['label' => 'My profile', 'section' => 'admin', 'sidebar_group' => null, 'available' => true])
        ->and($navigation->firstWhere('key', 'inventory'))->toMatchArray(['section' => 'group', 'sidebar_group' => null, 'available' => true])
        ->and($inDock)->toBe(['today', 'patients', 'my_queue', 'reports']);
    ($this->as)($doctor)->get('/clinic/inventory')->assertOk();

    // The owner's sidebar is unchanged: Stock stays under Inventory, and My profile is the practitioner's own entry.
    $owner = collect(($this->page)(($this->asOwner)(), '/clinic/dashboard')['props']['clinic']['navigation']);
    expect($owner->firstWhere('key', 'inventory')['sidebar_group'])->toBe('operations')
        ->and($owner->pluck('key')->all())->not->toContain('profile');
});

test('My profile is the signed-in member\'s own record, read-only, with no fee and nobody else\'s details', function () {
    $doctor = ($this->doctorMember)();
    $other = $this->f->doctor('Dr. Someone Else');
    PractitionerSchedule::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'clinic_employee_id' => $this->doctor->id, 'day_of_week' => 1, 'start_time' => '09:00:00', 'end_time' => '13:00:00', 'is_available' => true]);
    $this->doctor->practitionerProfile()->withoutGlobalScopes()->update(['registration_number' => 'KA-12345', 'consultation_fee' => 700]);

    $props = ($this->as)($doctor)->get('/clinic/my-profile')->assertOk()->assertInertia(fn (Assert $page) => $page->component('ClinicPortal/MyProfile/Show'))->viewData('page')['props'];
    $monday = collect($props['schedule'][0]['days'])->firstWhere('day', 'Monday');

    expect($props['employee']['name'])->toBe('Dr. Dashboard')
        ->and($props['practitioner']['registration']['number'])->toBe('KA-12345')
        ->and($props['practitioner'])->not->toHaveKeys(['consultation_fee', 'id'])
        ->and($monday['shifts'])->toBe(['09:00 to 13:00'])
        ->and(json_encode($props))->not->toContain('Dr. Someone Else')
        ->and($other->name)->toBe('Dr. Someone Else');
    // There is no way to name another member's record, and nothing here writes.
    ($this->as)($doctor)->get("/clinic/my-profile/{$other->id}")->assertNotFound();
    ($this->as)($doctor)->put('/clinic/my-profile')->assertStatus(405);
});

test('the doctor dashboard shows only this doctor\'s own treatments, follow-ups and lab cases, and no clinic money', function () {
    $doctor = ($this->doctorMember)();
    $other = $this->f->doctor('Dr. Someone Else');
    $patient = $this->f->patient('Meera', 'Nair');
    $stranger = $this->f->patient('Other', 'Person');
    $branch = $this->f->branch;
    $this->t->actAsOwner();
    $treatments = app(PatientTreatments::class);
    $treatments->startAdHoc($patient, 'dental', 'Zirconia crown', $this->doctor, $branch, $this->f->owner, ['sessions_planned' => 2]);
    $treatments->startAdHoc($stranger, 'dental', 'Braces', $other, $branch, $this->f->owner);

    $followUp = fn (Patient $for, ClinicEmployee $by, string $due, string $reason) => PatientFollowUp::create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $branch->id, 'patient_id' => $for->id, 'practitioner_id' => $by->id,
        'due_on' => $due, 'reason' => $reason, 'status' => PatientFollowUp::DUE, 'created_by' => $this->f->owner->id,
    ]);
    $followUp($patient, $this->doctor, '2026-10-12', 'Crown fitting review');
    $followUp($patient, $this->doctor, '2026-10-05', 'Missed check');
    $followUp($patient, $this->doctor, '2026-10-16', 'Suture check');
    $followUp($patient, $this->doctor, '2026-11-20', 'Far away');
    $followUp($stranger, $other, '2026-10-12', 'Not mine');

    $lab = fn (ClinicEmployee $by, LabCaseStatus $status, ?string $due, string $number) => LabOrder::create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $branch->id, 'patient_id' => $patient->id, 'requesting_doctor_id' => $by->id,
        'lab_order_number' => $number, 'status' => $status, 'delivery_due_date' => $due,
    ]);
    $lab($this->doctor, LabCaseStatus::InProduction, '2026-10-20', 'LB-1');
    $lab($this->doctor, LabCaseStatus::InProduction, '2026-10-08', 'LB-2');
    $lab($this->doctor, LabCaseStatus::ReadyForDelivery, '2026-10-15', 'LB-3');
    $lab($this->doctor, LabCaseStatus::Delivered, null, 'LB-4');
    $lab($other, LabCaseStatus::Requested, null, 'LB-5');

    $props = ($this->as)($doctor)->get('/clinic/consultations')->assertOk()->viewData('page')['props'];

    expect($props['active_treatments']['total'])->toBe(1)
        ->and($props['active_treatments']['rows'])->toHaveCount(1)
        ->and($props['active_treatments']['rows'][0])->toMatchArray(['title' => 'Zirconia crown', 'status' => 'in_progress'])
        ->and($props['active_treatments']['rows'][0]['patient']['name'])->toBe('Meera Nair')
        ->and($props['active_treatments']['rows'][0]['progress'])->toMatchArray(['done' => 0, 'total' => 2])
        ->and($props['follow_ups'])->toMatchArray(['today' => 1, 'overdue' => 1, 'upcoming' => 1])
        ->and(collect($props['follow_ups']['rows'])->pluck('reason')->all())->toBe(['Missed check', 'Crown fitting review', 'Suture check'])
        ->and($props['lab_cases'])->toBe(['pending' => 2, 'ready' => 1, 'received' => 1, 'delayed' => 1])
        ->and(array_keys($props['performance']))->toBe(['consultations_week', 'consultations_month', 'treatments_month'])
        // The dashboard is clinical: nothing here is a clinic figure in rupees.
        ->and($props)->not->toHaveKeys(['revenue', 'expenses', 'payroll', 'branches_compare']);
});

test('the owner looks across all branches or drills into one; the server alone decides who may see all', function () {
    $second = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Second Branch', 'status' => BranchStatus::Active]);

    ($this->asOwner)()->post('/clinic/branches/switch', ['branch_id' => null])->assertRedirect();
    expect(session(ClinicContext::SESSION_BRANCH_ID))->toBeNull();
    $all = ($this->page)($this->actingAs($this->f->owner), '/clinic/dashboard');
    expect($all['props']['scope'])->toMatchArray(['branch' => null, 'all_branches' => true, 'needs_branch' => false])
        // A patient is registered at one branch: no intake while looking across all of them.
        ->and($all['props']['actions'])->not->toHaveKey('new_case');

    $this->post('/clinic/branches/switch', ['branch_id' => $second->id])->assertRedirect();
    $one = ($this->page)($this->actingAs($this->f->owner), '/clinic/dashboard');
    expect($one['props']['scope']['branch'])->toBe(['id' => $second->id, 'name' => 'Second Branch'])
        ->and($one['props']['scope']['all_branches'])->toBeFalse();

    // Staff hold their roles per branch: no one but the owner may choose "all".
    $admin = ($this->member)(ClinicRole::ClinicAdmin);
    ($this->as)($admin)->post('/clinic/branches/switch', ['branch_id' => null])->assertForbidden();
    // And never a branch of another clinic.
    $foreign = Branch::factory()->create(['status' => BranchStatus::Active]);
    ($this->as)($admin)->post('/clinic/branches/switch', ['branch_id' => $foreign->id])->assertForbidden();
});

test('the sidebar lists only what the user may open, and says which destinations are not built yet', function () {
    $owner = ($this->page)(($this->asOwner)(), '/clinic/dashboard')['props']['clinic']['navigation'];
    $byKey = collect($owner)->keyBy('key');

    expect($byKey->keys()->all())->toBe(['dashboard', 'appointments', 'patients', 'front_desk', 'billing', 'expenses', 'reports', 'visits', 'follow_ups', 'lab', 'treatment_plans', 'investigations', 'department_work', 'messages', 'notifications', 'support', 'approvals', 'staff', 'roles', 'attendance', 'leave', 'tasks', 'payroll', 'documents', 'branches', 'services', 'settings', 'activity', 'subscription'])
        ->and($byKey['support']['available'])->toBeTrue()
        ->and($byKey['notifications']['available'])->toBeTrue()
        ->and($byKey)->not->toHaveKey('daily_closing')
        ->and($byKey['staff']['section'])->toBe('manage')
        ->and($byKey['front_desk']['label'])->toBe('Reception')
        ->and($byKey['dashboard']['available'])->toBeTrue()
        ->and($byKey['appointments']['available'])->toBeTrue()
        ->and($byKey['billing']['available'])->toBeTrue()
        ->and($byKey['billing']['section'])->toBe('main');
});

test('New Case and Repeat Case are not sidebar items, and the intake opens only for the front office', function () {
    $owner = ($this->page)(($this->asOwner)())['props']['clinic'];
    $doctor = ($this->page)(($this->as)(($this->doctorMember)()))['props']['clinic'];

    expect(collect($owner['navigation'])->pluck('key')->all())->not->toContain('new_case', 'repeat_case')
        ->and($owner['intake'])->toBe(['available' => true, 'can_register' => true])
        ->and($doctor['intake'])->toBe(['available' => false, 'can_register' => false]);
});

test('keeps the onboarding gate: an unfinished clinic is held on onboarding, not shown the dashboard', function () {
    OnboardingProgress::create([
        'organization_id' => $this->f->clinic->organization_id, 'current_step' => 'clinic_profile', 'status' => 'pending', 'completed_steps' => [],
    ]);

    ($this->asOwner)()->get(route('dashboard'))->assertRedirect(route('clinic.onboarding.index'));
    ($this->asOwner)()->get('/clinic/dashboard')->assertRedirect(route('clinic.onboarding.index'));
});

test('the Calendar, booking and check-in stay where they were', function () {
    $reception = ($this->member)(ClinicRole::Receptionist);
    ($this->as)($reception)->get('/clinic/appointments')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('ClinicPortal/Appointments/Index', true)->where('can.check_in', true));
    ($this->as)($reception)->getJson('/clinic/reception/intake')->assertOk();

    $billing = ($this->member)(ClinicRole::BillingStaff);
    ($this->as)($billing)->get('/clinic/appointments')->assertForbidden();
});

test('a staff member who works at two branches signs in at one they hold a role in, not with no access', function () {
    $second = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Second Branch', 'status' => BranchStatus::Active]);
    [$user, $session] = ($this->member)(ClinicRole::Receptionist);
    unset($session[ClinicContext::SESSION_BRANCH_ID]);

    $this->actingAs($user)->withSession($session)->get('/clinic/reception')->assertOk();

    expect(session(ClinicContext::SESSION_BRANCH_ID))->toBe($this->f->branch->id)
        ->and($second->id)->not->toBe($this->f->branch->id);
});
