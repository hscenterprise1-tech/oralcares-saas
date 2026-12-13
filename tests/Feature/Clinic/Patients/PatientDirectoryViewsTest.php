<?php

use App\AppointmentStatus;
use App\BranchStatus;
use App\ClinicMembershipStatus;
use App\ClinicRole;
use App\LabCaseStatus;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ClinicalEncounter;
use App\Models\ClinicEmployee;
use App\Models\ClinicMembership;
use App\Models\LabOrder;
use App\Models\Patient;
use App\Models\PatientFollowUp;
use App\Models\PatientVisit;
use App\Models\User;
use App\PatientStatus;
use App\Services\ClinicContext;
use App\Services\ClinicRoleAssignmentService;
use App\Services\Patient\PatientBranchActivityRecorder;
use App\UserType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\TreatmentFixture;

/**
 * The directory's role views: who starts where (Reception on Today, a
 * doctor on their assigned patients, the owner on everyone), what Today
 * means (an attended visit on the clinic's local date), the assigned doctor
 * and branch on each patient, and the contact rule — all decided on the
 * server, never by what the page shows.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-17 10:00', 'Asia/Kolkata'));
    $this->t = TreatmentFixture::make();
    $this->f = $this->t->f;
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $this->props = function ($as, string $query = ''): array {
        $props = [];
        $as->get('/clinic/patients'.$query)->assertOk()->assertInertia(function (Assert $page) use (&$props) {
            $page->component('ClinicPortal/Patients/Index', true);
            $props = $page->toArray()['props'];
        });

        return $props;
    };
    $this->names = fn (array $props): array => collect($props['patients']['data'])->pluck('name')->sort()->values()->all();
    // A visit on a clinic-local date (wall-clock digits, as check-in writes them).
    $this->visit = function (Patient $patient, string $date, string $status = 'checked_in', ?int $doctorId = null, ?int $branchId = null): PatientVisit {
        return PatientVisit::withoutGlobalScopes()->create([
            'clinic_id' => $this->f->clinic->id, 'branch_id' => $branchId ?? $this->f->branch->id, 'patient_id' => $patient->id,
            'doctor_id' => $doctorId, 'registration_type' => 'new', 'visit_date' => $date, 'visit_status' => $status, 'queue_status' => 'waiting',
        ]);
    };
    $this->as = fn (User $user, array $session) => $this->actingAs($user)->withSession($session);
    // A patient registered at a moment on the clinic's clock (`created_at` is the registration).
    $this->registeredAt = function (string $clinicTime, string $first, string $last, array $attributes = []): Patient {
        $now = now();
        $this->travelTo(CarbonImmutable::parse($clinicTime, 'Asia/Kolkata'));
        $patient = $this->f->patient($first, $last, $attributes);
        $this->travelTo($now);

        return $patient;
    };
});

test('reception opens on everyone it may see and can switch to today\'s patients', function () {
    [$reception, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    ($this->visit)($this->f->patient('Asha', 'Today'), '2026-10-17');
    ($this->registeredAt)('2026-10-16 18:00', 'Bina', 'Earlier');

    $all = ($this->props)(($this->as)($reception, $session));
    expect($all['audience'])->toBe('reception')
        ->and($all['filters']['view'])->toBe('all')
        ->and($all['options']['views'])->toBe(['all', 'today'])
        ->and(($this->names)($all))->toBe(['Asha Today', 'Bina Earlier']);

    $today = ($this->props)(($this->as)($reception, $session), '?view=today');
    expect($today['filters']['view'])->toBe('today')
        ->and(($this->names)($today))->toBe(['Asha Today'])
        ->and($today['patients']['data'][0]['today_visit'])->toBe(['branch' => 'Main Branch', 'status' => 'checked_in']);
});

test('today is everyone who attended on the clinic\'s own date, new or returning: not a bare registration, a cancelled visit or yesterday', function () {
    ($this->visit)($this->f->patient('Seen', 'Today'), '2026-10-17', 'completed');
    ($this->visit)($this->f->patient('With', 'Doctor'), '2026-10-17', 'in_progress');
    // Registered on an earlier day and back today: attended.
    ($this->visit)(($this->registeredAt)('2026-09-01 11:00', 'Came', 'Back'), '2026-10-17', 'checked_in');
    // Registered today but never checked in: not an attendee.
    $this->f->patient('Only', 'Registered');
    ($this->visit)($this->f->patient('Not', 'Checked'), '2026-10-17', 'registered');
    ($this->visit)($this->f->patient('Called', 'Off'), '2026-10-17', 'cancelled');
    ($this->visit)($this->f->patient('Came', 'Yesterday'), '2026-10-16');

    expect(($this->names)(($this->props)(($this->asOwner)(), '?view=today')))->toBe(['Came Back', 'Seen Today', 'With Doctor'])
        // All patients is the whole directory, attended or not.
        ->and(($this->props)(($this->asOwner)(), '?view=all')['patients']['data'])->toHaveCount(7);
});

test('just after local midnight, today is the clinic\'s new day, not the server\'s UTC date', function () {
    // 00:30 in the clinic is still the previous day in UTC.
    $this->travelTo(CarbonImmutable::parse('2026-10-18 00:30', 'Asia/Kolkata'));
    ($this->visit)($this->f->patient('Early', 'Bird'), '2026-10-18');
    ($this->visit)($this->f->patient('Late', 'Evening'), '2026-10-17');

    $props = ($this->props)(($this->asOwner)(), '?view=today');
    expect(($this->names)($props))->toBe(['Early Bird'])->and($props['today'])->toBe('2026-10-18');
});

test('the owner opens on everyone at the clinic, with today one tap away and no "my patients"', function () {
    $assigned = $this->f->patient('Asha', 'Assigned', ['current_practitioner_id' => $this->f->doctorA->id]);
    $this->f->patient('Bina', 'Unassigned');
    ($this->visit)($assigned, '2026-10-17');

    $props = ($this->props)(($this->asOwner)());
    expect($props['audience'])->toBe('owner')
        ->and($props['filters']['view'])->toBe('all')
        ->and($props['options']['views'])->toBe(['all', 'today'])
        ->and(($this->names)($props))->toBe(['Asha Assigned', 'Bina Unassigned'])
        // Today is one tap away.
        ->and(($this->names)(($this->props)(($this->asOwner)(), '?view=today')))->toBe(['Asha Assigned'])
        // Asking for a doctor's own list falls back to the owner's default.
        ->and(($this->props)(($this->asOwner)(), '?view=mine')['filters']['view'])->toBe('all');
});

test('a doctor opens on the patients assigned to them; today is their own visits; all is everyone they may open', function () {
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $me = $this->f->doctor('Dr. Own Patients', $user);
    $mine = $this->f->patient('Mine', 'Assigned', ['current_practitioner_id' => $me->id]);
    $theirs = $this->f->patient('Their', 'Patient', ['current_practitioner_id' => $this->f->doctorA->id]);
    ($this->visit)($mine, '2026-10-17', 'checked_in', $this->f->doctorA->id);
    ($this->visit)($theirs, '2026-10-17', 'checked_in', $me->id);

    $default = ($this->props)(($this->as)($user, $session));
    expect($default['audience'])->toBe('doctor')
        ->and($default['filters']['view'])->toBe('mine')
        ->and($default['options']['views'])->toBe(['mine', 'today', 'all'])
        ->and(($this->names)($default))->toBe(['Mine Assigned'])
        // In their own list another doctor cannot be asked for.
        ->and(($this->names)(($this->props)(($this->as)($user, $session), "?view=mine&practitioner_id={$this->f->doctorA->id}")))->toBe(['Mine Assigned'])
        // Today: the visits to this doctor, whoever the patient is assigned to.
        ->and(($this->names)(($this->props)(($this->as)($user, $session), '?view=today')))->toBe(['Their Patient'])
        // All: everyone they may open.
        ->and(($this->names)(($this->props)(($this->as)($user, $session), '?view=all')))->toBe(['Mine Assigned', 'Their Patient']);
});

test('a doctor limited to one branch sees nobody from another branch in any view', function () {
    $north = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'North', 'is_main' => false, 'status' => BranchStatus::Active]);
    $recorder = app(PatientBranchActivityRecorder::class);
    $user = User::factory()->create(['user_type' => UserType::ClinicUser]);
    $membership = ClinicMembership::factory()->create(['clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'has_all_branches_access' => false, 'status' => ClinicMembershipStatus::Active]);
    DB::table('branch_clinic_membership')->insert(['clinic_id' => $this->f->clinic->id, 'clinic_membership_id' => $membership->id, 'branch_id' => $north->id]);
    $this->f->memberWithRole(ClinicRole::Doctor);
    app(ClinicRoleAssignmentService::class)->syncRoles($user, [ClinicRole::Doctor->value], [$north]);
    $me = $this->f->doctor('Dr. North', $user);
    $session = [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $north->id];

    $northern = $this->f->patient('North', 'Patient');
    $recorder->record($this->f->clinic->id, $northern->id, $north->id, now(), 'registration');
    // Assigned to this doctor and seen by them today, but only at the main branch.
    $elsewhere = $this->f->patient('Main', 'Patient', ['current_practitioner_id' => $me->id]);
    $recorder->record($this->f->clinic->id, $elsewhere->id, $this->f->branch->id, now(), 'registration');
    ($this->visit)($elsewhere, '2026-10-17', 'checked_in', $me->id);

    foreach (['mine', 'today'] as $view) {
        expect(($this->props)(($this->as)($user, $session), "?view={$view}")['patients']['data'])->toBe([]);
    }
    expect(($this->names)(($this->props)(($this->as)($user, $session), '?view=all')))->toBe(['North Patient'])
        ->and(($this->props)(($this->as)($user, $session), "?view=all&branch_id={$this->f->branch->id}")['patients']['data'])->toBe([]);
});

test('each patient carries the assigned doctor, or none, and the doctor filter uses the same assignment', function () {
    $this->f->patient('Asha', 'Assigned', ['current_practitioner_id' => $this->f->doctorA->id]);
    $this->f->patient('Bina', 'Other', ['current_practitioner_id' => $this->f->doctorB->id]);
    $this->f->patient('Chetan', 'Unassigned');

    $rows = collect(($this->props)(($this->asOwner)(), '?view=all')['patients']['data'])->keyBy('name');
    expect($rows['Asha Assigned']['assigned_doctor'])->toBe(['id' => $this->f->doctorA->id, 'name' => 'Dr. Asha Mehta', 'at_clinic' => true])
        ->and($rows['Chetan Unassigned']['assigned_doctor'])->toBeNull()
        ->and(($this->names)(($this->props)(($this->asOwner)(), "?view=all&practitioner_id={$this->f->doctorA->id}")))->toBe(['Asha Assigned'])
        ->and(($this->names)(($this->props)(($this->asOwner)(), '?view=all&practitioner_id=none')))->toBe(['Chetan Unassigned']);

    $this->f->doctorB->update(['status' => 'inactive']);
    expect(collect(($this->props)(($this->asOwner)(), '?view=all')['patients']['data'])->firstWhere('name', 'Bina Other')['assigned_doctor']['at_clinic'])->toBeFalse();
});

test('the branch shown is where the patient was last seen among the member\'s branches, with how many others', function () {
    $north = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'North', 'is_main' => false, 'status' => BranchStatus::Active]);
    $recorder = app(PatientBranchActivityRecorder::class);
    $both = $this->f->patient('Both', 'Branches');
    $recorder->record($this->f->clinic->id, $both->id, $this->f->branch->id, now()->subDays(3), 'visit');
    $recorder->record($this->f->clinic->id, $both->id, $north->id, now()->subDay(), 'visit');
    $this->f->patient('Never', 'Seen');
    ($this->visit)($both, '2026-10-17', 'checked_in', null, $north->id);

    $rows = collect(($this->props)(($this->asOwner)(), '?view=all')['patients']['data'])->keyBy('name');
    expect($rows['Both Branches']['last_branch'])->toBe('North')
        ->and($rows['Both Branches']['other_branch_count'])->toBe(1)
        ->and($rows['Never Seen']['last_branch'])->toBeNull()
        ->and($rows['Never Seen']['last_activity_at'])->toBeNull();

    // Today, the branch is today's visit's; the branch filter narrows Today by that visit.
    expect(($this->props)(($this->asOwner)(), '?view=today')['patients']['data'][0]['today_visit']['branch'])->toBe('North')
        ->and(($this->props)(($this->asOwner)(), "?view=today&branch_id={$this->f->branch->id}")['patients']['data'])->toBe([]);
});

test('the full mobile number and email reach only members whose work is contacting patients', function () {
    $this->f->patient('Asha', 'Menon', ['phone' => '9811122334', 'email' => 'asha@example.com']);
    [$billing, $billingSession] = $this->f->memberWithRole(ClinicRole::BillingStaff);
    [$reception, $receptionSession] = $this->f->memberWithRole(ClinicRole::Receptionist);

    $billed = ($this->props)(($this->as)($billing, $billingSession), '?view=all')['patients']['data'][0];
    expect($billed['phone'])->toBeNull()->and($billed['email'])->toBeNull()->and($billed['phone_last_digits'])->toBe('2334');
    $this->actingAs($billing)->withSession($billingSession)->getJson('/clinic/patients/directory')->assertOk()
        ->assertJsonPath('data.0.phone', null)->assertJsonPath('data.0.email', null)->assertJsonPath('data.0.phone_last_digits', '2334');

    $desk = ($this->props)(($this->as)($reception, $receptionSession), '?view=all')['patients']['data'][0];
    expect($desk['phone'])->toBe('9811122334')->and($desk['email'])->toBe('asha@example.com');
});

test('search, filters and pages work inside Today and keep to it', function () {
    foreach (range(1, 27) as $i) {
        $this->travel(1)->minutes();
        ($this->visit)($this->f->patient('Visitor', sprintf('No%02d', $i)), '2026-10-17');
    }
    ($this->registeredAt)('2026-10-16 12:00', 'Visitor', 'Absent');

    $first = ($this->props)(($this->asOwner)(), '?view=today');
    expect($first['patients']['data'])->toHaveCount(25)->and($first['patients']['data'][0]['name'])->toBe('Visitor No27');
    $second = ($this->props)(($this->asOwner)(), '?view=today&cursor='.urlencode($first['patients']['next_cursor']));
    expect(collect($second['patients']['data'])->pluck('name')->all())->toBe(['Visitor No02', 'Visitor No01'])
        ->and(($this->names)(($this->props)(($this->asOwner)(), '?view=today&q=Absent')))->toBe([])
        ->and(($this->names)(($this->props)(($this->asOwner)(), '?view=all&q=Absent')))->toBe(['Visitor Absent']);
});

test('there is no active / inactive / archived workflow: every patient record is listed whatever an old row says, and only merged duplicates and deleted records stay out', function () {
    $this->f->patient('Asha', 'Current');
    $this->f->patient('Legacy', 'Inactive', ['status' => PatientStatus::Inactive]);
    $this->f->patient('Gone', 'Patient', ['status' => PatientStatus::Deleted]);
    $this->f->patient('Old', 'Duplicate', ['status' => PatientStatus::Merged]);

    $props = ($this->props)(($this->asOwner)(), '?view=all');
    expect($props['options']['statuses'])->toHaveCount(2)
        ->and($props['filters']['status'])->toBe('')
        ->and(($this->names)($props))->toBe(['Asha Current', 'Legacy Inactive']);

    // Status filter filters working records by their specific status
    expect(($this->names)(($this->props)(($this->asOwner)(), '?view=all&status=inactive')))->toBe(['Legacy Inactive'])
        ->and(($this->names)(($this->props)(($this->asOwner)(), '?view=all&status=active')))->toBe(['Asha Current']);
    // An old "inactive" record is an ordinary patient: searchable, and opens in Patient 360.
    $legacy = Patient::query()->withoutGlobalScopes()->where('first_name', 'Legacy')->firstOrFail();
    expect(($this->names)(($this->props)(($this->asOwner)(), '?view=all&q=Legacy')))->toBe(['Legacy Inactive']);
    ($this->asOwner)()->get("/clinic/patients/{$legacy->id}")->assertOk();
});

test('a page with doctors, branches and today\'s visits costs the same queries at any size', function () {
    foreach (range(1, 12) as $i) {
        $this->travel(1)->minutes();
        $patient = $this->f->patient("Patient{$i}", 'Test', ['current_practitioner_id' => $i % 2 ? $this->f->doctorA->id : $this->f->doctorB->id]);
        app(PatientBranchActivityRecorder::class)->record($this->f->clinic->id, $patient->id, $this->f->branch->id, now(), 'visit');
        ($this->visit)($patient, '2026-10-17');
    }
    $count = function (int $perPage) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->asOwner)()->getJson("/clinic/patients/directory?view=today&per_page={$perPage}")->assertOk()->assertJsonCount($perPage, 'data');
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $count(1);

    expect($count(12))->toBe($count(2));
});

test('a doctor\'s list carries each patient\'s next booking and only their own open work; nobody else gets those columns', function () {
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $me = $this->f->doctor('Dr. Own Work', $user);
    $patient = $this->f->patient('Meera', 'Nair', ['current_practitioner_id' => $me->id]);
    $quiet = $this->f->patient('Quiet', 'Patient', ['current_practitioner_id' => $me->id]);
    $clinic = $this->f->clinic;

    $book = fn (Patient $for, string $at, AppointmentStatus $status) => Appointment::withoutGlobalScopes()->create([
        'organization_id' => $clinic->organization_id, 'clinic_id' => $clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $for->id,
        'practitioner_id' => $me->id, 'scheduled_at' => $at, 'duration_minutes' => 30, 'status' => $status,
    ]);
    $book($patient, '2026-10-10 09:00:00', AppointmentStatus::Completed);
    $book($patient, '2026-10-18 09:00:00', AppointmentStatus::Cancelled);
    $book($patient, '2026-10-22 16:30:00', AppointmentStatus::Scheduled);
    $book($patient, '2026-10-20 15:00:00', AppointmentStatus::Confirmed);

    $followUp = fn (ClinicEmployee $by, string $due) => PatientFollowUp::create([
        'clinic_id' => $clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $patient->id, 'practitioner_id' => $by->id,
        'due_on' => $due, 'reason' => 'Check', 'status' => PatientFollowUp::DUE, 'created_by' => $this->f->owner->id,
    ]);
    $followUp($me, '2026-10-17');
    $followUp($me, '2026-10-05');
    $followUp($me, '2026-11-30');
    $followUp($this->f->doctorA, '2026-10-16');

    $encounter = fn (ClinicEmployee $by, ?string $finalizedAt) => ClinicalEncounter::withoutGlobalScopes()->create([
        'organization_id' => $clinic->organization_id, 'clinic_id' => $clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $patient->id,
        'doctor_id' => $by->id, 'encounter_number' => 'ENC-'.fake()->unique()->numerify('######'), 'status' => 'in_progress',
        'started_at' => now(), 'finalized_at' => $finalizedAt,
    ]);
    $encounter($me, null);
    $encounter($me, now()->toDateTimeString());
    $encounter($this->f->doctorA, null);

    $lab = fn (ClinicEmployee $by, LabCaseStatus $status, string $number) => LabOrder::create([
        'clinic_id' => $clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $patient->id, 'requesting_doctor_id' => $by->id,
        'lab_order_number' => $number, 'status' => $status,
    ]);
    $lab($me, LabCaseStatus::InProduction, 'LB-1');
    $lab($me, LabCaseStatus::Fitted, 'LB-2');
    $lab($this->f->doctorA, LabCaseStatus::Requested, 'LB-3');

    $rows = fn (array $props) => collect($props['patients']['data'])->keyBy('name');
    $mine = $rows(($this->props)(($this->as)($user, $session)));

    expect($mine['Meera Nair']['next_appointment'])->toBe(['at' => '2026-10-20T15:00:00', 'doctor' => 'Dr. Own Work'])
        ->and($mine['Meera Nair']['clinical_tasks'])->toBe(['follow_ups_due' => 2, 'draft_notes' => 1, 'lab_open' => 1])
        ->and($mine['Quiet Patient']['next_appointment'])->toBeNull()
        ->and($mine['Quiet Patient']['clinical_tasks'])->toBe(['follow_ups_due' => 0, 'draft_notes' => 0, 'lab_open' => 0]);

    // Follow-up due is the viewing doctor's own, today or overdue: another doctor's follow-up does not count.
    $due = ($this->props)(($this->as)($user, $session), '?follow_up_due=1');
    expect(($this->names)($due))->toBe(['Meera Nair'])->and($due['filters']['follow_up_due'])->toBe('1');
    $theirOnly = $this->f->patient('Only', 'Theirs', ['current_practitioner_id' => $me->id]);
    PatientFollowUp::create([
        'clinic_id' => $clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $theirOnly->id, 'practitioner_id' => $this->f->doctorA->id,
        'due_on' => '2026-10-01', 'reason' => 'Other', 'status' => PatientFollowUp::DUE, 'created_by' => $this->f->owner->id,
    ]);
    expect(($this->names)(($this->props)(($this->as)($user, $session), '?follow_up_due=1')))->toBe(['Meera Nair']);

    // The same filter works through the JSON directory, and the owner's list carries no clinical columns.
    ($this->as)($user, $session)->getJson('/clinic/patients/directory?follow_up_due=1')->assertOk()->assertJsonCount(1, 'data');
    $owner = ($this->props)(($this->asOwner)());
    expect($owner['patients']['data'][0]['next_appointment'])->toBeNull()->and($owner['patients']['data'][0]['clinical_tasks'])->toBeNull();
});

test('a doctor\'s own list also holds the patients they consulted or saw without being assigned, and nobody else\'s', function () {
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $me = $this->f->doctor('Dr. Consulted', $user);
    $clinic = $this->f->clinic;
    $encounter = fn (Patient $patient, ClinicEmployee $by, array $attributes = []) => ClinicalEncounter::withoutGlobalScopes()->create([
        'organization_id' => $clinic->organization_id, 'clinic_id' => $clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $patient->id,
        'doctor_id' => $by->id, 'encounter_number' => 'ENC-'.fake()->unique()->numerify('######'), 'status' => 'completed', 'started_at' => now(), ...$attributes,
    ]);

    // Assigned to another doctor, but this one consulted them.
    $consulted = $this->f->patient('Consulted', 'Earlier', ['current_practitioner_id' => $this->f->doctorA->id]);
    $encounter($consulted, $me);
    // Seen on a visit, never assigned.
    ($this->visit)($this->f->patient('Seen', 'Earlier'), '2026-10-01', 'completed', $me->id);

    // None of these makes a patient this doctor's own.
    $encounter($this->f->patient('Cancelled', 'Consult'), $me, ['status' => 'cancelled']);
    $encounter($this->f->patient('Voided', 'Consult'), $me, ['voided_at' => now()]);
    $encounter($this->f->patient('Other', 'Doctors'), $this->f->doctorA);
    ($this->visit)($this->f->patient('Only', 'Waiting'), '2026-10-17', 'waiting', $me->id);

    // Another clinic's patient never appears, even on a record that names this doctor.
    $other = TreatmentFixture::make('other-treatment-clinic');
    $stranger = $other->f->patient('Stranger', 'Elsewhere');
    ClinicalEncounter::withoutGlobalScopes()->create([
        'organization_id' => $other->f->clinic->organization_id, 'clinic_id' => $other->f->clinic->id, 'branch_id' => $other->f->branch->id,
        'patient_id' => $stranger->id, 'doctor_id' => $me->id, 'encounter_number' => 'ENC-X-1', 'status' => 'completed', 'started_at' => now(),
    ]);

    expect(($this->names)(($this->props)(($this->as)($user, $session), '?view=mine')))->toBe(['Consulted Earlier', 'Seen Earlier']);
    ($this->as)($user, $session)->getJson('/clinic/patients/directory?view=mine')->assertOk()->assertJsonCount(2, 'data');
    ($this->as)($user, $session)->get("/clinic/patients/{$consulted->id}")->assertOk();
    ($this->as)($user, $session)->get("/clinic/patients/{$stranger->id}")->assertForbidden();
});

test('a consultation at a branch the doctor no longer works at does not put the patient on their list', function () {
    $north = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'North', 'is_main' => false, 'status' => BranchStatus::Active]);
    $recorder = app(PatientBranchActivityRecorder::class);
    $user = User::factory()->create(['user_type' => UserType::ClinicUser]);
    $membership = ClinicMembership::factory()->create(['clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'has_all_branches_access' => false, 'status' => ClinicMembershipStatus::Active]);
    DB::table('branch_clinic_membership')->insert(['clinic_id' => $this->f->clinic->id, 'clinic_membership_id' => $membership->id, 'branch_id' => $north->id]);
    $this->f->memberWithRole(ClinicRole::Doctor);
    app(ClinicRoleAssignmentService::class)->syncRoles($user, [ClinicRole::Doctor->value], [$north]);
    $me = $this->f->doctor('Dr. North Only', $user);
    $session = [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $north->id];

    foreach (['Here' => $north->id, 'There' => $this->f->branch->id] as $first => $branchId) {
        $patient = $this->f->patient($first, 'Consult');
        $recorder->record($this->f->clinic->id, $patient->id, $north->id, now(), 'registration');
        ClinicalEncounter::withoutGlobalScopes()->create([
            'organization_id' => $this->f->clinic->organization_id, 'clinic_id' => $this->f->clinic->id, 'branch_id' => $branchId, 'patient_id' => $patient->id,
            'doctor_id' => $me->id, 'encounter_number' => "ENC-{$first}", 'status' => 'completed', 'started_at' => now(),
        ]);
    }

    expect(($this->names)(($this->props)(($this->as)($user, $session), '?view=mine')))->toBe(['Here Consult']);
});
