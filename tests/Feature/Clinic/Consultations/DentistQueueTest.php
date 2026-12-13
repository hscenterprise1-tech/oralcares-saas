<?php

use App\AppointmentStatus;
use App\BranchStatus;
use App\ClinicRole;
use App\LabCaseStatus;
use App\Models\Branch;
use App\Models\ClinicalEncounter;
use App\Models\ClinicQueueItem;
use App\Models\LabOrder;
use App\Models\Patient;
use App\Models\PatientFollowUp;
use App\QueueItemStatus;
use App\Services\Reception\ReceptionCheckIn;
use App\Services\Reception\VisitContext;
use App\Services\Treatment\PatientTreatments;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\TreatmentFixture;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-06 10:00', 'Asia/Kolkata'));
    $this->t = TreatmentFixture::make();
    $this->f = $this->t->f;
    [$this->doctorUser, $this->doctorSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->me = $this->f->doctor('Dr. Queue', $this->doctorUser);
    $this->other = $this->f->doctor('Dr. Other');
    $this->asDoctor = fn () => $this->actingAs($this->doctorUser)->withSession($this->doctorSession);
    $this->checkIn = fn (Patient $patient, $doctor = null, string $reason = 'Tooth pain'): ClinicQueueItem => app(ReceptionCheckIn::class)->checkIn(
        $this->f->clinic, $this->f->branch, $patient, doctor: $doctor ?? $this->me,
        context: VisitContext::fromInput($this->f->clinic, ['visit_specialty' => 'dental', 'visit_reason' => $reason]),
    )->fresh();
});

test('My Queue lists only this dentist\'s patients, with what the desk recorded, and starting twice opens one consultation', function () {
    $mine = $this->f->patient('Rahul', 'Patel');
    $item = ($this->checkIn)($mine);
    ($this->checkIn)($this->f->patient('Someone', 'Else'), $this->other);

    ($this->asDoctor)()->get('/clinic/consultations/queue')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('ClinicPortal/Today/Queue')
        ->has('today.waiting', 1)
        ->where('today.waiting.0.patient.name', 'Rahul Patel')
        ->where('today.waiting.0.registration', 'new')
        ->where('today.waiting.0.visit.reason', 'Tooth pain')
        ->where('today.waiting.0.doctor', 'Dr. Queue')
        ->where('today.waiting.0.links.start', route('clinic.consultations.start-from-queue', $item))
        ->has('gone', 0));

    ($this->asDoctor)()->post("/clinic/consultations/queue/{$item->id}")->assertRedirect();
    ($this->asDoctor)()->post("/clinic/consultations/queue/{$item->id}")->assertRedirect();

    expect(ClinicalEncounter::withoutGlobalScopes()->where('patient_id', $mine->id)->count())->toBe(1);
    ($this->asDoctor)()->get('/clinic/consultations/queue')->assertInertia(fn (Assert $page) => $page
        ->has('today.waiting', 0)
        ->has('today.in_consultation', 1));
});

test('cancelled and not-come visits of today are listed apart, and another dentist\'s are not', function () {
    ($this->checkIn)($this->f->patient('Cancelled', 'Walkin'))->update(['status' => QueueItemStatus::Cancelled]);
    ($this->checkIn)($this->f->patient('Not', 'Mine'), $this->other)->update(['status' => QueueItemStatus::Cancelled]);
    $this->f->appointment($this->f->patient('Missed', 'Booking'), $this->me, CarbonImmutable::parse('2026-10-06 09:00'), AppointmentStatus::NoShow);
    $this->f->appointment($this->f->patient('Old', 'Booking'), $this->me, CarbonImmutable::parse('2026-10-05 09:00'), AppointmentStatus::NoShow);

    $gone = ($this->asDoctor)()->get('/clinic/consultations/queue')->assertOk()->viewData('page')['props']['gone'];

    expect(collect($gone)->map(fn (array $row) => [$row['name'], $row['what']])->all())
        ->toBe([['Cancelled Walkin', 'Cancelled'], ['Missed Booking', 'Did not come']]);
});

test('the dashboard lists only the dentist\'s open lab cases, each opening on the patient record; fitted ones are gone', function () {
    $patient = $this->f->patient('Meera', 'Nair');
    $elsewhere = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Second Branch', 'status' => BranchStatus::Active]);
    $lab = fn (string $number, LabCaseStatus $status, $by, ?Branch $branch = null, ?string $due = null) => LabOrder::create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => ($branch ?? $this->f->branch)->id, 'patient_id' => $patient->id,
        'requesting_doctor_id' => $by->id, 'lab_order_number' => $number, 'status' => $status, 'delivery_due_date' => $due,
    ]);
    $late = $lab('LB-1', LabCaseStatus::InProduction, $this->me, due: '2026-10-02');
    $lab('LB-2', LabCaseStatus::Fitted, $this->me);
    $lab('LB-3', LabCaseStatus::Completed, $this->me);
    $lab('LB-4', LabCaseStatus::Cancelled, $this->me);
    $lab('LB-5', LabCaseStatus::Requested, $this->other);

    $rows = ($this->asDoctor)()->get('/clinic/consultations')->assertOk()->viewData('page')['props']['lab_pending'];

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray(['id' => $late->id, 'status' => 'Being made', 'delayed' => true, 'url' => route('clinic.patients.show', ['patient' => $patient->id, 'tab' => 'plans', 'view' => 'lab'])])
        ->and($rows[0]['patient']['name'])->toBe('Meera Nair');
});

test('a member who is not a practitioner is sent to the dashboard, and a member without clinical access is refused', function () {
    [$nurse, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->actingAs($nurse)->withSession($session)->get('/clinic/consultations/queue')->assertRedirect(route('clinic.consultations.index'));

    [$desk, $deskSession] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $this->actingAs($desk)->withSession($deskSession)->get('/clinic/consultations/queue')->assertForbidden();
});

test('My Patients holds a patient whose open treatment or coming follow-up is this dentist\'s, and nobody else\'s', function () {
    $treated = $this->f->patient('Open', 'Treatment');
    $followed = $this->f->patient('Coming', 'Followup');
    $this->f->patient('Not', 'Mine');
    $this->t->actAsOwner();
    app(PatientTreatments::class)->startAdHoc($treated, 'dental', 'Zirconia crown', $this->me, $this->f->branch, $this->f->owner);
    PatientFollowUp::create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $followed->id, 'practitioner_id' => $this->me->id,
        'due_on' => '2026-10-20', 'reason' => 'Review', 'status' => PatientFollowUp::DUE, 'created_by' => $this->f->owner->id,
    ]);

    $rows = collect(($this->asDoctor)()->getJson('/clinic/patients/directory?view=mine')->assertOk()->json('data'))->keyBy('name');

    expect($rows->keys()->sort()->values()->all())->toBe(['Coming Followup', 'Open Treatment'])
        ->and($rows['Coming Followup']['next_follow_up'])->toBe('2026-10-20')
        ->and($rows['Open Treatment']['next_follow_up'])->toBeNull();
});
