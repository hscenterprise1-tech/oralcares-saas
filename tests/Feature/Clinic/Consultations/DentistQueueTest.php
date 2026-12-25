<?php

use App\AppointmentStatus;
use App\BranchStatus;
use App\ClinicPermission;
use App\ClinicRole;
use App\LabCaseStatus;
use App\Models\Branch;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedure;
use App\Models\ClinicalProcedurePrice;
use App\Models\ClinicQueueItem;
use App\Models\LabOrder;
use App\Models\Leave;
use App\Models\Patient;
use App\Models\PatientFollowUp;
use App\Models\PractitionerSchedule;
use App\QueueItemStatus;
use App\Services\BillingService;
use App\Services\Clinical\DoctorToday;
use App\Services\Reception\FrontDesk;
use App\Services\Reception\ReceptionCheckIn;
use App\Services\Reception\VisitContext;
use App\Services\Treatment\PatientTreatments;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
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
    $treated = $this->f->patient('Open', 'Treatment', ['current_practitioner_id' => $this->me->id]);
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

test('the dentist\'s day carries, per patient, the last signed visit and the open treatment, read in a fixed number of queries', function () {
    $patient = $this->f->patient('Rahul', 'Patel', ['current_practitioner_id' => $this->me->id]);
    $this->t->actAs($this->doctorUser, $this->doctorSession);
    app(PatientTreatments::class)->startAdHoc($patient, 'dental', 'Zirconia crown', $this->me, $this->f->branch, $this->doctorUser);
    ClinicalEncounter::factory()->create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $patient->id, 'doctor_id' => $this->me->id, 'chief_complaint' => 'Sensitivity', 'finalized_at' => now()->subWeek()]);
    ($this->checkIn)($patient);
    ($this->checkIn)($this->f->patient('First', 'Timer'));

    ($this->asDoctor)()->get('/clinic/consultations')->assertInertia(fn (Assert $page) => $page
        ->where("briefs.{$patient->id}.work.title", 'Zirconia crown')
        ->where("briefs.{$patient->id}.last.complaint", 'Sensitivity')
        ->has('briefs', 2));

    $count = function (array $ids): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(DoctorToday::class)->briefs($this->f->clinic, $ids);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };
    $ids = Patient::withoutGlobalScopes()->where('clinic_id', $this->f->clinic->id)->pluck('id')->all();

    expect($count($ids))->toBeLessThanOrEqual($count([$patient->id]));
});

test('a physiotherapist\'s day keeps its own dashboard, with no dental briefs', function () {
    $this->me->practitionerProfile()->withoutGlobalScopes()->update(['specialty' => 'Physiotherapist']);

    ($this->asDoctor)()->get('/clinic/consultations')->assertInertia(fn (Assert $page) => $page->where('briefs', null));
});

test('the header says whether the dentist is on duty, from their own timetable and approved leave', function () {
    $duty = fn () => app(DoctorToday::class)->availability($this->f->clinic, $this->f->branch, $this->me);

    expect($duty())->toBe(['state' => 'unset', 'hours' => []]);

    // 2026-10-06 is a Tuesday (day 2); another doctor's hours are never read.
    PractitionerSchedule::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'clinic_employee_id' => $this->other->id, 'day_of_week' => 2, 'start_time' => '08:00', 'end_time' => '12:00', 'is_available' => true]);
    PractitionerSchedule::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'clinic_employee_id' => $this->me->id, 'day_of_week' => 3, 'start_time' => '10:00', 'end_time' => '18:00', 'is_available' => true]);

    expect($duty())->toBe(['state' => 'off', 'hours' => []]);

    PractitionerSchedule::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'clinic_employee_id' => $this->me->id, 'day_of_week' => 2, 'start_time' => '09:30', 'end_time' => '17:00', 'is_available' => true]);

    expect($duty())->toBe(['state' => 'on', 'hours' => [['from' => '09:30', 'to' => '17:00']]]);

    Leave::create(['clinic_id' => $this->f->clinic->id, 'employee_id' => $this->me->id, 'leave_type' => 'casual', 'status' => Leave::APPROVED, 'start_date' => '2026-10-06', 'end_date' => '2026-10-07']);

    ($this->asDoctor)()->get('/clinic/consultations')->assertInertia(fn (Assert $page) => $page->where('availability.state', 'leave'));
});

test('the appointment card carries the dentist\'s own bookings for tomorrow', function () {
    $this->f->appointment($this->f->patient('Next', 'Day'), $this->me, CarbonImmutable::parse('2026-10-07 10:00'));
    $this->f->appointment($this->f->patient('Other', 'Doctor'), $this->other, CarbonImmutable::parse('2026-10-07 11:00'));

    ($this->asDoctor)()->get('/clinic/consultations')->assertInertia(fn (Assert $page) => $page
        ->has('tomorrow', 1)
        ->where('tomorrow.0.patient.name', 'Next Day'));
});

test('a finished visit that is not billed yet opens its checkout, only for a dentist who may bill', function () {
    $scaling = ClinicalProcedure::create(['clinic_id' => $this->f->clinic->id, 'code' => 'SCL', 'name' => 'Scaling', 'category' => 'Preventive', 'is_active' => true]);
    ClinicalProcedurePrice::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => null, 'clinical_procedure_id' => $scaling->id, 'price' => 1200, 'is_available' => true]);
    $patient = $this->f->patient('Finished', 'Visit');
    $item = ($this->checkIn)($patient);
    ($this->asDoctor)()->post("/clinic/consultations/queue/{$item->id}");
    $encounter = ClinicalEncounter::withoutGlobalScopes()->where('patient_id', $patient->id)->firstOrFail();
    ($this->asDoctor)()->patchJson("/clinic/consultations/{$encounter->id}/draft", ['lock_version' => 0, 'chief_complaint' => 'Bleeding gums'])->assertOk();
    ($this->asDoctor)()->post("/clinic/consultations/{$encounter->id}/procedures", ['clinical_procedure_id' => $scaling->id])->assertSessionHasNoErrors();
    ($this->asDoctor)()->post("/clinic/consultations/{$encounter->id}/finalize")->assertSessionHasNoErrors();

    $visit = fn (bool $mayBill) => ((array) app(FrontDesk::class)->dayPayments($this->f->clinic, $this->f->branch, [$encounter->id], [$patient->id], false, $mayBill)['visits'])[$encounter->id];

    expect($visit(true))->toBe(['state' => 'not_billed', 'collect' => null, 'checkout' => route('clinic.billing.checkout', $encounter->id)])
        ->and($visit(false)['checkout'])->toBeNull();
});

test('money is on the dentist\'s day only while they may take payments', function () {
    $patient = $this->f->patient('Owes', 'Money');
    ($this->checkIn)($patient);
    $procedure = ClinicalProcedure::firstOrCreate(['clinic_id' => $this->f->clinic->id, 'code' => 'SC'], ['name' => 'Scaling', 'category' => 'Dental', 'is_active' => true]);
    $bill = app(BillingService::class)->createBill($this->f->clinic, $patient, $this->f->branch, [['clinical_procedure_id' => $procedure->id, 'unit_price' => 800]], doctor: $this->me);

    ($this->asDoctor)()->get('/clinic/consultations')->assertInertia(fn (Assert $page) => $page
        ->where("money.owed.{$patient->id}.url", route('clinic.billing.payments.store', $bill->id))
        ->where("money.owed.{$patient->id}.amount", fn ($amount) => (float) $amount === (float) $bill->outstanding_balance));

    Role::findByName(ClinicRole::Doctor->value, 'web')->revokePermissionTo(ClinicPermission::PaymentCollect->value);

    ($this->asDoctor)()->get('/clinic/consultations')->assertInertia(fn (Assert $page) => $page->where('money', null));
});

test('a booked patient can be marked arrived only by a dentist who also runs the front desk', function () {
    ($this->asDoctor)()->get('/clinic/consultations')->assertInertia(fn (Assert $page) => $page->where('links.check_in', null));
});
