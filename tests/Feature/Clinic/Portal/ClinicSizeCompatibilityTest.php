<?php

use App\BranchStatus;
use App\ClinicMembershipStatus;
use App\ClinicPermission;
use App\ClinicRole;
use App\Mail\StaffInvitationMail;
use App\Models;
use App\Services\ClinicContext;
use App\Services\Staff\ClinicCustomAccess;
use App\Services\Staff\ClinicRolePermissions;
use App\UserType;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\ReceptionFixture;

/*
 * The same product for a one-person clinic and a full team: each shape walks a
 * patient from registration to the closed day through the real routes, and the
 * logins around them open only what they were given.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    Http::fake();
    Mail::fake();
    $this->withoutMiddleware(ThrottleRequests::class);
    // As a real database has it: every permission and standard role exists, whoever holds one.
    setPermissionsTeamId(null);
    foreach (ClinicPermission::cases() as $permission) {
        Permission::firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
    }
    foreach (ClinicRole::cases() as $role) {
        Role::firstOrCreate(['name' => $role->value, 'guard_name' => 'web', 'branch_id' => null])->syncPermissions($role->permissions());
    }
});

/**
 * @param  array<string, ClinicRole>  $members  login label => standard role
 * @param  array<string, list<string>>  $custom  login label => the permissions of a custom role
 * @param  array<string, int>  $limits
 */
function sizedClinic(bool $ownerTreats, array $members = [], array $custom = [], array $limits = []): object
{
    $clinic = new class
    {
        public ReceptionFixture $f;

        /** @var array<string, array{0: Models\User, 1: array<string, int>}> */
        public array $logins = [];

        /** @var array<string, Models\ClinicEmployee> */
        public array $doctors = [];

        public bool $ownerTreats;
    };
    $f = new ReceptionFixture;
    $f->clinic = Models\Clinic::factory()->create(['slug' => 'sized-clinic', 'specialties' => ['dental']]);
    $f->branch = Models\Branch::factory()->create(['clinic_id' => $f->clinic->id, 'name' => 'Main Branch', 'is_main' => true, 'status' => BranchStatus::Active]);
    $plan = Models\CompanyPlan::factory()->create();
    $plan->features()->sync(collect(['patients', 'appointments', 'queue', 'billing', 'whatsapp', 'reports'])
        ->map(fn (string $key) => (Models\CompanyFeature::where('key', $key)->first() ?? Models\CompanyFeature::factory()->create(['key' => $key]))->id)->all());
    Models\CompanySubscription::factory()->create(['clinic_id' => $f->clinic->id, 'company_plan_id' => $plan->id] + $limits);

    $login = function (bool $isOwner) use ($f): array {
        $user = Models\User::factory()->create(['user_type' => UserType::ClinicUser]);
        $membership = Models\ClinicMembership::factory()->create(['clinic_id' => $f->clinic->id, 'user_id' => $user->id, 'is_primary_owner' => $isOwner, 'has_all_branches_access' => true, 'status' => ClinicMembershipStatus::Active]);

        return [$user, [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $f->branch->id]];
    };
    $employ = fn (Models\User $user, string $name) => Models\ClinicEmployee::create(['clinic_id' => $f->clinic->id, 'user_id' => $user->id, 'name' => $name, 'email' => $user->email, 'status' => 'active']);

    $clinic->f = $f;
    $clinic->ownerTreats = $ownerTreats;
    $clinic->logins['owner'] = $login(true);
    $f->owner = $clinic->logins['owner'][0];
    $f->session = $clinic->logins['owner'][1];
    if ($ownerTreats) {
        $clinic->doctors['owner'] = $f->doctor('Dr. Owner', $f->owner);
    } else {
        $employ($f->owner, 'Owner Person');
    }
    foreach ($members as $label => $role) {
        $clinic->logins[$label] = $f->memberWithRole($role);
        $role === ClinicRole::Doctor
            ? $clinic->doctors[$label] = $f->doctor('Dr. '.ucfirst($label), $clinic->logins[$label][0])
            : $employ($clinic->logins[$label][0], ucfirst($label).' Person');
    }
    foreach ($custom as $label => $permissions) {
        $clinic->logins[$label] = $login(false);
        $employ($clinic->logins[$label][0], ucfirst($label).' Person');
        $access = app(ClinicCustomAccess::class);
        $role = $access->create($f->clinic, ucfirst($label), null, $f->owner);
        foreach ($permissions as $permission) {
            $access->setPermission($role, ClinicPermission::from($permission), true, $f->owner);
        }
        $access->assign(Models\ClinicMembership::query()->withoutGlobalScopes()->findOrFail($clinic->logins[$label][1][ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID]), [$role->id], $f->owner);
    }

    return $clinic;
}

/** A fresh request as one login. "owner*" is the owner with the owner's privileges in effect. */
function signedIn(object $clinic, string $who): mixed
{
    $test = test();
    app()->forgetScopedInstances();
    foreach (app('router')->getRoutes() as $route) {
        $route->flushController();
    }
    app('auth')->forgetGuards();
    ClinicRolePermissions::flush();
    $test->flushSession();
    [$user, $session] = $clinic->logins[rtrim($who, '*')];
    $test->actingAs($user->fresh())->withSession($session);
    if ($who === 'owner*' && $clinic->ownerTreats) {
        $test->post('/clinic/owner-mode', ['password' => 'password'])->assertSessionHasNoErrors();
    }

    return $test;
}

dataset('clinic shapes', [
    'only the owner, who is the doctor' => [true, [], [], 'owner', 'owner', ['max_users' => 1, 'max_doctors' => 1, 'max_staff' => 0, 'max_branches' => 1]],
    'owner doctor and reception' => [true, ['reception' => ClinicRole::Receptionist], [], 'reception', 'reception', []],
    'owner doctor and billing staff' => [true, ['billing' => ClinicRole::BillingStaff], [], 'owner', 'billing', []],
    'owner, two doctors and reception' => [false, ['doctora' => ClinicRole::Doctor, 'doctorb' => ClinicRole::Doctor, 'reception' => ClinicRole::Receptionist], [], 'reception', 'reception', []],
    'many doctors and staff' => [false, ['doctora' => ClinicRole::Doctor, 'doctorb' => ClinicRole::Doctor, 'doctorc' => ClinicRole::Doctor, 'reception' => ClinicRole::Receptionist, 'billing' => ClinicRole::BillingStaff, 'admin' => ClinicRole::ClinicAdmin], [], 'reception', 'billing', []],
    'owner doctor with custom roles' => [true, [], ['assistant' => ['patient.view', 'patient.search', 'patient.create', 'appointment.view', 'appointment.create', 'front_office.operate', 'queue.manage', 'visit.view', 'visit.create'], 'cashier' => ['patient.view', 'billing.view', 'payment.collect']], 'assistant', 'cashier', []],
]);

test('a patient goes from registration to the closed day in every clinic shape', function (bool $ownerTreats, array $members, array $custom, string $desk, string $cashier, array $limits) {
    $clinic = sizedClinic($ownerTreats, $members, $custom, $limits);
    $f = $clinic->f;
    $scaling = Models\ClinicalProcedure::create(['clinic_id' => $f->clinic->id, 'code' => 'SCL', 'name' => 'Scaling', 'category' => 'Preventive', 'is_active' => true]);
    Models\ClinicalProcedurePrice::create(['clinic_id' => $f->clinic->id, 'branch_id' => null, 'clinical_procedure_id' => $scaling->id, 'price' => 1200, 'is_available' => true]);
    $practitioner = reset($clinic->doctors);
    $new = ['first_name' => 'Asha', 'last_name' => 'Rao', 'phone' => '9812345678', 'gender' => 'female', 'age' => 30];

    signedIn($clinic, $desk)->postJson('/clinic/patients', $new)->assertCreated();
    signedIn($clinic, $desk)->postJson('/clinic/patients', $new)->assertStatus(409);
    $patient = Models\Patient::query()->withoutGlobalScopes()->where('clinic_id', $f->clinic->id)->sole();
    signedIn($clinic, $desk)->post('/clinic/appointments', ['patient_id' => $patient->id, 'practitioner_id' => $practitioner->id, 'scheduled_at' => '2026-10-16 11:00'])->assertSessionHasNoErrors();

    // No doctor named: the desk need not choose one.
    signedIn($clinic, $desk)->postJson('/clinic/reception/check-in', ['patient_id' => $patient->id])->assertCreated();
    $item = Models\ClinicQueueItem::query()->withoutGlobalScopes()->sole();
    expect(collect($clinic->doctors)->pluck('id'))->toContain($item->doctor_id);
    $doctorLogin = collect($clinic->doctors)->search(fn ($employee) => $employee->id === $item->doctor_id);

    signedIn($clinic, $doctorLogin)->post("/clinic/consultations/queue/{$item->id}")->assertSessionHasNoErrors();
    $encounter = Models\ClinicalEncounter::query()->withoutGlobalScopes()->where('patient_id', $patient->id)->sole();
    signedIn($clinic, $doctorLogin)->post("/clinic/consultations/{$encounter->id}/prescription")->assertSessionHasNoErrors();
    $prescription = Models\Prescription::query()->withoutGlobalScopes()->where('encounter_id', $encounter->id)->sole();
    signedIn($clinic, $doctorLogin)->post("/clinic/prescriptions/{$prescription->id}/items", ['drug_name' => 'Amoxicillin', 'dosage' => '1 tablet', 'frequency' => '1-0-1', 'duration' => '5 days'])->assertSessionHasNoErrors();
    signedIn($clinic, $doctorLogin)->post("/clinic/prescriptions/{$prescription->id}/finalize")->assertSessionHasNoErrors();
    signedIn($clinic, $doctorLogin)->post("/clinic/consultations/{$encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Bleeding gums', 'diagnosis' => 'Gingivitis'],
        'findings' => [['tooth' => 36, 'condition' => 'caries', 'surfaces' => ['O']]],
        'work' => [['procedure_id' => $scaling->id, 'tooth' => 36, 'done' => true]],
    ])->assertSessionHasNoErrors();
    expect($encounter->fresh()->isFinalized())->toBeTrue()
        ->and(Models\PatientDentalChart::query()->withoutGlobalScopes()->where('patient_id', $patient->id)->exists())->toBeTrue();

    // The treating doctor (an owner-doctor without Owner Mode too) can open the bill from the visit.
    signedIn($clinic, $doctorLogin)->get("/clinic/billing/checkout/{$encounter->id}")->assertOk();

    // Raising a bill needs `billing.create`; a cashier without it takes the money on a bill the doctor raised.
    $biller = $cashier === 'cashier' ? $doctorLogin : $cashier;
    $lines = signedIn($clinic, $biller)->get("/clinic/billing/checkout/{$encounter->id}")->assertOk()->viewData('page')['props']['lines'];
    signedIn($clinic, $biller)->post("/clinic/billing/checkout/{$encounter->id}", ['prices' => collect($lines)->mapWithKeys(fn (array $line) => [$line['key'] => $line['unit_price']])->all()])->assertSessionHasNoErrors();
    $bill = Models\PatientBilling::query()->withoutGlobalScopes()->sole();
    signedIn($clinic, $cashier)->post("/clinic/billing/bills/{$bill->id}/payments", ['method' => 'cash', 'amount' => 1200])->assertSessionHasNoErrors();
    expect($bill->fresh()->status->value)->toBe('paid');

    // Refunding is never implied by taking money.
    if ($cashier !== 'owner') {
        signedIn($clinic, $cashier)->post("/clinic/billing/bills/{$bill->id}/refunds", ['amount' => 100, 'reason' => 'Goodwill', 'method' => 'cash'])->assertForbidden();
    }
    signedIn($clinic, 'owner*')->post("/clinic/billing/bills/{$bill->id}/refunds", ['amount' => 100, 'reason' => 'Goodwill', 'method' => 'cash'])->assertSessionHasNoErrors();

    // Closing the day is its own permission: the desk has it; a solo owner closes in Owner Mode.
    $closer = isset($clinic->logins['reception']) ? 'reception' : 'owner*';
    signedIn($clinic, $closer)->postJson('/clinic/reception/day-closing', ['date' => '2026-10-15', 'counted_cash' => 1100, 'opening_cash' => 0])->assertCreated();

    // The patient comes back: the same record, a new visit.
    signedIn($clinic, $desk)->postJson('/clinic/reception/check-in', ['patient_id' => $patient->id])->assertCreated();
    expect(Models\Patient::query()->withoutGlobalScopes()->where('clinic_id', $f->clinic->id)->count())->toBe(1);

    $sent = Models\Notification::query()->where('clinic_id', $f->clinic->id)->where('recipient_type', 'patient')->pluck('event_key')->map(fn (string $key) => str($key)->before(':')->value());
    expect($sent)->toContain('appointment_confirmed', 'checkin', 'prescription', 'bill', 'receipt');
})->with('clinic shapes');

test('money beyond the standard role is only what the owner grants', function () {
    $clinic = sizedClinic(false, ['reception' => ClinicRole::Receptionist, 'billing' => ClinicRole::BillingStaff, 'admin' => ClinicRole::ClinicAdmin, 'doctora' => ClinicRole::Doctor, 'doctorb' => ClinicRole::Doctor]);
    $f = $clinic->f;
    $patient = $f->patient('Asha', 'Rao', ['current_practitioner_id' => $clinic->doctors['doctora']->id]);

    signedIn($clinic, 'admin')->get('/clinic/billing')->assertForbidden();
    signedIn($clinic, 'reception')->get('/clinic/reports')->assertForbidden();
    signedIn($clinic, 'reception')->get('/clinic/admin/settings')->assertForbidden();
    signedIn($clinic, 'billing')->get('/clinic/billing')->assertOk();
    signedIn($clinic, 'doctora')->get('/clinic/billing')->assertForbidden();
    signedIn($clinic, 'doctora')->get("/clinic/patients/{$patient->id}")->assertOk();
    signedIn($clinic, 'doctorb')->get("/clinic/patients/{$patient->id}")->assertForbidden();

    app(ClinicRolePermissions::class)->set($f->clinic, ClinicRole::ClinicAdmin, ClinicPermission::BillingView, true, $f->owner);
    signedIn($clinic, 'admin')->get('/clinic/billing')->assertOk();
    signedIn($clinic, 'admin')->get('/clinic/expenses')->assertForbidden();
});

test('plan seats hold through invite, deactivation and reactivation', function () {
    $clinic = sizedClinic(true, ['reception' => ClinicRole::Receptionist], limits: ['max_users' => 3, 'max_doctors' => 1, 'max_staff' => 2, 'max_branches' => 1]);
    $f = $clinic->f;
    $hire = function (string $name, ClinicRole $role) use ($f): Models\ClinicEmployee {
        $employee = Models\ClinicEmployee::create(['clinic_id' => $f->clinic->id, 'name' => $name, 'email' => str($name)->slug().'@example.com', 'status' => 'active']);
        $employee->branches()->sync([$f->branch->id]);
        setPermissionsTeamId(null);
        $employee->roles()->sync([Role::query()->where('name', $role->value)->whereNull('branch_id')->value('id')]);

        return $employee;
    };
    $invite = fn (Models\ClinicEmployee $employee) => signedIn($clinic, 'owner*')->post('/clinic/admin/invitations', ['clinic_employee_id' => $employee->id, 'email' => $employee->email]);
    $join = function (Models\ClinicEmployee $employee): void {
        $mail = Mail::queued(StaffInvitationMail::class)->last();
        $url = collect(get_object_vars($mail))->first(fn ($value) => is_string($value) && str_contains($value, 'invitations/accept'));
        app('auth')->forgetGuards();
        test()->flushSession();
        test()->post($url, ['password' => 'Password123!', 'password_confirmation' => 'Password123!']);
        expect($employee->fresh()->user_id)->not->toBeNull();
    };

    $invite($hire('Second Doctor', ClinicRole::Doctor))->assertSessionHas('error');
    $one = $hire('Desk One', ClinicRole::Receptionist);
    $invite($one)->assertSessionHas('success');
    $join($one);
    $two = $hire('Desk Two', ClinicRole::Receptionist);
    $invite($two)->assertSessionHas('error');

    signedIn($clinic, 'owner*')->patch("/clinic/admin/employees/{$one->id}/status", ['status' => 'inactive', 'reason' => 'Left the clinic'])->assertSessionHasNoErrors();
    $invite($two)->assertSessionHas('success');
    $join($two);
    signedIn($clinic, 'owner*')->patch("/clinic/admin/employees/{$one->id}/status", ['status' => 'active']);
    expect($one->fresh()->status->value)->toBe('inactive');
});
