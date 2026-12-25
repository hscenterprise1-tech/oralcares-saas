<?php

use App\ClinicPermission;
use App\ClinicRole;
use App\Models;
use App\Services\ClinicContext;
use App\Services\Staff\ClinicCustomAccess;
use App\Services\Staff\ClinicRolePermissions;
use App\Support\ClinicAccess\DeskStaffing;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\ReceptionFixture;

/*
 * An owner who also treats, working in Doctor Mode: the front desk's patient
 * work, so a one-person clinic can run, and nothing of the clinic's management
 * or money beyond what a doctor takes at the visit. Their reach over records
 * stays a doctor's.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    Http::fake();
    Mail::fake();
    Storage::fake('local');
    Storage::fake('private');
    $this->withoutMiddleware(ThrottleRequests::class);
    setPermissionsTeamId(null);
    foreach (ClinicPermission::cases() as $permission) {
        Permission::firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
    }
    foreach (ClinicRole::cases() as $role) {
        Role::firstOrCreate(['name' => $role->value, 'guard_name' => 'web', 'branch_id' => null])->syncPermissions($role->permissions());
    }
});

/** One owner who is a doctor, and no other doctor unless one is added. */
function ownerDoctorClinic(): ReceptionFixture
{
    $f = ReceptionFixture::make('owner-doctor');
    // The shared fixture starts with two doctors: this clinic has only its owner.
    foreach ([$f->doctorA, $f->doctorB] as $employee) {
        $employee->practitionerProfile()->withoutGlobalScopes()->delete();
        $employee->delete();
    }
    $f->doctorA = $f->doctor('Dr. Owner', $f->owner);

    return $f;
}

/** @param  array{0: Models\User, 1: array<string, int>}  $login */
function freshAs(array $login, bool $ownerMode = false): mixed
{
    $test = test();
    app()->forgetScopedInstances();
    foreach (app('router')->getRoutes() as $route) {
        $route->flushController();
    }
    app('auth')->forgetGuards();
    ClinicRolePermissions::flush();
    $test->flushSession();
    $test->actingAs($login[0]->fresh())->withSession($login[1]);
    if ($ownerMode) {
        $test->post('/clinic/owner-mode', ['password' => 'password'])->assertSessionHasNoErrors();
    }

    return $test;
}

test('owner-only pages and changes are closed in Doctor Mode, on every method', function () {
    $f = ownerDoctorClinic();
    [$reception, $receptionSession] = $f->memberWithRole(ClinicRole::Receptionist);
    $owner = [$f->owner, $f->session];
    $member = $receptionSession[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID];
    $custom = app(ClinicCustomAccess::class)->create($f->clinic, 'Keep me', null, $f->owner);

    foreach (['/clinic/admin/roles', '/clinic/admin/access', '/clinic/admin/access-history', '/clinic/activity', '/clinic/subscription'] as $page) {
        // A visit inside the portal is offered the password prompt; a typed address is refused.
        freshAs($owner)->get($page)->assertForbidden();
        freshAs($owner)->getJson($page)->assertForbidden()->assertHeader('X-Owner-Mode-Required', 'inactive');
        freshAs($owner, ownerMode: true)->get($page)->assertOk();
        freshAs([$reception, $receptionSession])->get($page)->assertForbidden();
    }

    $writes = [
        ['put', '/clinic/admin/roles/Receptionist/permissions', ['permission' => 'refund.process', 'granted' => true]],
        ['post', '/clinic/admin/roles/Receptionist/reset', []],
        ['post', '/clinic/admin/roles/custom', ['name' => 'Without a password']],
        ['put', "/clinic/admin/roles/custom/{$custom->id}/permissions", ['permission' => 'refund.process', 'granted' => true]],
        ['delete', "/clinic/admin/roles/custom/{$custom->id}", []],
        ['put', "/clinic/admin/access/{$member}/roles", ['roles' => [$custom->id]]],
        ['put', "/clinic/admin/access/{$member}/permissions", ['permission' => 'refund.process', 'granted' => true]],
        ['post', '/clinic/admin/access-history/1/undo', []],
        ['get', '/clinic/admin/access-preview', []],
        ['put', '/clinic/leave/allowance', ['days' => [array_key_first(config('clinic_staff.leave_types')) => 99]]],
    ];
    $before = fn () => [
        DB::table('clinic_role_permission_overrides')->count(), DB::table('clinic_member_permission_overrides')->count(),
        DB::table('clinic_member_custom_roles')->count(), DB::table('clinic_custom_roles')->count(), DB::table('clinic_custom_role_permissions')->count(),
        json_encode(DB::table('clinics')->where('id', $f->clinic->id)->first()),
    ];
    $untouched = $before();
    foreach ($writes as [$method, $uri, $data]) {
        freshAs($owner)->json(strtoupper($method), $uri, $data)->assertForbidden();
    }
    expect($before())->toBe($untouched);

    freshAs($owner, ownerMode: true)->put('/clinic/leave/allowance', ['days' => [array_key_first(config('clinic_staff.leave_types')) => 99]])->assertSessionHas('success');
    freshAs($owner, ownerMode: true)->put('/clinic/admin/roles/Receptionist/permissions', ['permission' => 'refund.process', 'granted' => true])->assertSessionHasNoErrors();
});

test('the refusal tells the owner to turn on Owner Mode, not to ask an admin', function () {
    $f = ownerDoctorClinic();

    freshAs([$f->owner, $f->session])->get('/clinic/activity')->assertForbidden()
        ->assertSee('Turn on Owner Mode from your account menu')->assertDontSee('ask an admin');
});

test('Doctor Mode gives the desk’s patient work and nothing of management or money beyond the visit', function () {
    $f = ownerDoctorClinic();
    $owner = [$f->owner, $f->session];

    foreach (['/clinic/reception', '/clinic/appointments', '/clinic/consultations', '/clinic/patients'] as $page) {
        freshAs($owner)->get($page)->assertOk();
    }
    foreach (['/clinic/billing', '/clinic/expenses', '/clinic/payroll', '/clinic/reception/day-closing', '/clinic/admin/settings', '/clinic/admin/employees', '/clinic/admin/branches', '/clinic/whatsapp'] as $page) {
        freshAs($owner)->get($page)->assertForbidden();
    }

    $context = freshAs($owner)->get('/clinic/dashboard')->assertOk()->viewData('page')['props'];
    $actions = array_keys($context['actions']);
    expect($actions)->toContain('new_case', 'repeat_case', 'find_patient', 'book_appointment', 'front_desk', 'start_consultation')
        ->not->toContain('day_closing', 'staff', 'settings', 'payroll', 'add_expense', 'process_refund', 'financial_summary_page');
    // One doctor who is also the desk: each figure once.
    $cards = array_column($context['layout'], 'id');
    expect($cards)->toContain('my_waiting', 'my_patients_today', 'patient_queue', 'new_today')
        ->not->toContain('waiting', 'visits_today', 'with_doctor', 'completed_visits');
});

test('where someone else runs the desk, the doctor-owner keeps the access but not a second copy on the Dashboard', function () {
    $f = ownerDoctorClinic();
    $owner = [$f->owner, $f->session];
    $staffing = fn () => app(DeskStaffing::class)->coveredByOthers($f->clinic, $f->branch);
    expect($staffing())->toBeFalse();

    [$reception] = $f->memberWithRole(ClinicRole::Receptionist);
    expect($staffing())->toBeTrue();
    $patient = $f->patient('Asha', 'Rao');
    $actions = array_keys(freshAs($owner)->get('/clinic/dashboard')->viewData('page')['props']['actions']);
    expect($actions)->toContain('start_consultation')->not->toContain('new_case', 'repeat_case', 'book_appointment', 'front_desk');

    // The access itself stays: they can still check a patient in without Owner Mode.
    freshAs($owner)->postJson('/clinic/reception/check-in', ['patient_id' => $patient->id, 'practitioner_id' => $f->doctorA->id])->assertCreated();

    // A receptionist who leaves no longer counts.
    Models\ClinicMembership::query()->withoutGlobalScopes()->where('user_id', $reception->id)->update(['status' => 'suspended']);
    expect($staffing())->toBeFalse();
});

test('a custom role that runs the desk counts as desk staff, and a receptionist without the permission does not', function () {
    $f = ownerDoctorClinic();
    $staffing = fn () => app(DeskStaffing::class)->coveredByOthers($f->clinic, $f->branch);
    [, $session] = $f->memberWithRole(ClinicRole::Receptionist);
    app(ClinicRolePermissions::class)->set($f->clinic, ClinicRole::Receptionist, ClinicPermission::FrontOffice, false, $f->owner);
    ClinicRolePermissions::flush();
    expect($staffing())->toBeFalse();

    $membership = Models\ClinicMembership::query()->withoutGlobalScopes()->findOrFail($session[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID]);
    $access = app(ClinicCustomAccess::class);
    $assistant = $access->create($f->clinic, 'Assistant', null, $f->owner);
    $access->setPermission($assistant, ClinicPermission::FrontOffice, true, $f->owner);
    $access->assign($membership, [$assistant->id], $f->owner);
    $access->forget();
    expect($staffing())->toBeTrue();
});

test('with another doctor in the clinic, desk work names any patient but records stay the doctor’s own', function () {
    $f = ownerDoctorClinic();
    $owner = [$f->owner, $f->session];
    [$colleagueUser, $colleagueSession] = $f->memberWithRole(ClinicRole::Doctor);
    $colleague = $f->doctor('Dr. Colleague', $colleagueUser);
    $theirs = $f->patient('Meena', 'Iyer', ['current_practitioner_id' => $colleague->id]);

    freshAs($owner)->get("/clinic/patients/{$theirs->id}")->assertForbidden();
    freshAs($owner)->getJson('/clinic/reception/check-in/search?q=Meena')->assertOk()->assertJsonPath('patients.0.id', $theirs->id);
    freshAs($owner)->post('/clinic/appointments', ['patient_id' => $theirs->id, 'practitioner_id' => $colleague->id, 'scheduled_at' => '2026-10-16 11:00'])->assertSessionHasNoErrors()->assertRedirect();
    freshAs($owner)->postJson('/clinic/reception/check-in', ['patient_id' => $theirs->id, 'practitioner_id' => $colleague->id])->assertCreated();

    $item = Models\ClinicQueueItem::query()->withoutGlobalScopes()->sole();
    freshAs([$colleagueUser, $colleagueSession])->post("/clinic/consultations/queue/{$item->id}")->assertSessionHasNoErrors();
    $encounter = Models\ClinicalEncounter::query()->withoutGlobalScopes()->sole();
    // Booking and checking a patient in does not open their record.
    freshAs($owner)->get("/clinic/patients/{$theirs->id}")->assertForbidden();
    freshAs($owner)->get("/clinic/consultations/{$encounter->id}")->assertForbidden();
    freshAs($owner, ownerMode: true)->get("/clinic/patients/{$theirs->id}")->assertOk();
});

test('a one-doctor clinic opens the record of a patient it has only just registered', function () {
    $f = ownerDoctorClinic();
    $owner = [$f->owner, $f->session];

    freshAs($owner)->postJson('/clinic/patients', ['first_name' => 'New', 'last_name' => 'Patient', 'phone' => '9800000009', 'gender' => 'female', 'age' => 30])->assertCreated();
    $patient = Models\Patient::query()->withoutGlobalScopes()->where('phone', 'like', '%9800000009')->sole();

    freshAs($owner)->get("/clinic/patients/{$patient->id}")->assertOk();
});

test('Doctor Mode opens nothing a doctor cannot, apart from the desk’s work', function () {
    set_time_limit(0);
    $f = ownerDoctorClinic();
    $doctor = $f->memberWithRole(ClinicRole::Doctor);
    $member = $f->doctor('Dr. Member', $doctor[0]);
    // Record 1 exists for the routes that name one, and is the colleague's own, so reach does not decide the answer for them.
    $patient = $f->patient('Meena', 'Iyer', ['current_practitioner_id' => $member->id]);
    $f->appointment($patient, $member, CarbonImmutable::parse('2026-10-16 11:00', 'Asia/Kolkata'));
    $status = function (array $login, string $method, string $uri): int {
        DB::beginTransaction();
        try {
            return freshAs($login)->json($method, $uri, [])->status();
        } finally {
            DB::rollBack();
        }
    };

    $beyond = [];
    foreach (app('router')->getRoutes() as $route) {
        $uri = $route->uri();
        if (! str_starts_with($uri, 'clinic/') || preg_match('/login|logout|password|invitation|onboarding|owner-mode|two-factor/', $uri)) {
            continue;
        }
        $method = $route->methods()[0];
        $path = '/'.preg_replace('/\{[^}]+\}/', '1', $uri);
        $owner = $status([$f->owner, $f->session], $method, $path);
        if ($owner !== 403 && $status($doctor, $method, $path) === 403) {
            $beyond[] = (string) ($route->getName() ?: "{$method} {$uri}");
        }
    }

    $desk = fn (string $name) => str($name)->is(['clinic.reception', 'clinic.reception.*', 'clinic.queue', 'clinic.queue.*', 'clinic.appointments.*', 'clinic.patients.*', 'clinic.visits.*', 'clinic.dashboard.patients', 'clinic.messages.*']);

    expect(array_values(array_filter($beyond, fn (string $name) => ! $desk($name))))->toBe([])
        ->and(array_values(array_filter($beyond, fn (string $name) => str_contains($name, 'day-closing'))))->toBe([]);
});
