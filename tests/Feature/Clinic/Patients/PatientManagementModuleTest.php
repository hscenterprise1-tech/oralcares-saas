<?php

use App\AppointmentStatus;
use App\BranchStatus;
use App\ClinicMembershipStatus;
use App\ClinicRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ClinicEmployee;
use App\Models\ClinicMembership;
use App\Models\DeletionRequest;
use App\Models\PatientBranchActivity;
use App\Models\PatientMerge;
use App\Models\PatientTimelineEvent;
use App\Models\User;
use App\PatientStatus;
use App\Services\ClinicContext;
use App\Services\ClinicRoleAssignmentService;
use App\Services\Patient\PatientBranchActivityRecorder;
use App\UserType;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\ReceptionFixture;

/**
 * Patient management, the rules that hold across screens: what each role is
 * sent, what a closed record (deleted or merged) still allows, what a
 * branch-limited member can reach by id, and merging, restoring and sharing.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make();
    $this->patient = $this->f->patient('Meera', 'Iyer', ['phone' => '9812345670']);
    // Placed at the main branch, so a second branch does not take them off its calendar.
    $this->f->doctorA->branches()->sync([$this->f->branch->id]);
    app(PatientBranchActivityRecorder::class)->record($this->f->clinic->id, $this->patient->id, $this->f->branch->id, now(), 'registration');
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
    $this->asRole = function (ClinicRole $role) {
        [$user, $session] = $this->f->memberWithRole($role);

        return fn () => $this->actingAs($user)->withSession($session);
    };
    $this->north = fn () => Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'North Branch', 'is_main' => false, 'status' => BranchStatus::Active]);
    /* A member limited to one branch. */
    $this->limitedTo = function (Branch $branch, ClinicRole $role = ClinicRole::Receptionist) {
        $this->f->memberWithRole($role);
        $user = User::factory()->create(['user_type' => UserType::ClinicUser]);
        $membership = ClinicMembership::factory()->create([
            'clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'is_primary_owner' => false,
            'has_all_branches_access' => false, 'status' => ClinicMembershipStatus::Active,
        ]);
        $membership->assignedBranches()->attach($branch->id);
        app(ClinicRoleAssignmentService::class)->syncRoles($user, [$role->value], [$branch]);
        $session = [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $branch->id];

        return fn () => $this->actingAs($user)->withSession($session);
    };
    $this->act = fn (string $action, int $target, array $payload = []) => ['action' => $action, 'target_id' => $target, 'reason' => 'Checked at the front desk today', 'payload' => $payload];
    $this->delete = fn () => ($this->asOwner)()->post('/clinic/approvals/direct', ($this->act)('patient.delete', $this->patient->id))->assertSessionHasNoErrors();
});

test('the edit page sends medical notes to clinical roles only, and only they may write them', function () {
    $this->patient->medicalHistory()->create(['clinic_id' => $this->f->clinic->id, 'organization_id' => $this->f->clinic->organization_id, 'notes' => 'On blood thinners']);
    $reception = ($this->asRole)(ClinicRole::Receptionist);

    $reception()->get("/clinic/patients/{$this->patient->id}/edit")->assertOk()
        ->assertDontSee('On blood thinners')
        ->assertInertia(fn ($page) => $page->where('patient.notes', ''));
    $reception()->put("/clinic/patients/{$this->patient->id}", ['medical_notes' => 'Changed at the desk', 'last_name' => 'Iyer', 'gender' => 'male'])->assertForbidden();

    ($this->asOwner)()->get("/clinic/patients/{$this->patient->id}/edit")->assertOk()
        ->assertInertia(fn ($page) => $page->where('patient.notes', 'On blood thinners'));
    expect($this->patient->medicalHistory()->value('notes'))->toBe('On blood thinners');
});

test('patient search sends the full mobile only to members who contact patients', function () {
    $reception = ($this->asRole)(ClinicRole::Receptionist);
    $reception()->getJson('/clinic/search/patients?q=Meera')->assertOk()
        ->assertJsonPath('0.phone', '9812345670')->assertJsonMissingPath('0.phone_last_digits');

    $billing = ($this->asRole)(ClinicRole::BillingStaff);
    $billing()->getJson('/clinic/search/patients?q=Meera')->assertOk()
        ->assertJsonPath('0.phone', null)->assertJsonPath('0.phone_last_digits', '5670')
        ->assertDontSee('9812345670');
});

test('a deleted record leaves search and every page about it, and does not block registering again', function () {
    $reception = ($this->asRole)(ClinicRole::Receptionist);
    ($this->delete)();

    $reception()->getJson('/clinic/search/patients?q=Meera')->assertOk()->assertExactJson([]);
    foreach (['print', 'print-and-send', 'edit', 'consents', '360/visits', '360/documents'] as $page) {
        $reception()->get("/clinic/patients/{$this->patient->id}/{$page}")->assertForbidden();
    }
    $reception()->postJson('/clinic/patients/check-duplicate', ['phone' => '9812345670', 'first_name' => 'Meera'])
        ->assertOk()->assertJsonPath('has_duplicates', false);
});

test('a merged record and another branch’s patient cannot be booked by id', function () {
    $merged = $this->f->patient('Old', 'Record', ['status' => PatientStatus::Merged]);
    app(PatientBranchActivityRecorder::class)->record($this->f->clinic->id, $merged->id, $this->f->branch->id, now(), 'registration');
    $book = fn (int $patientId) => ['patient_id' => $patientId, 'practitioner_id' => $this->f->doctorA->id, 'scheduled_at' => '2026-12-18 11:00:00', 'duration_minutes' => 30];
    $reception = ($this->asRole)(ClinicRole::Receptionist);

    $reception()->post('/clinic/appointments', $book($merged->id))->assertSessionHasErrors('patient_id');

    $north = ($this->north)();
    $elsewhere = $this->f->patient('North', 'Only');
    app(PatientBranchActivityRecorder::class)->record($this->f->clinic->id, $elsewhere->id, $north->id, now(), 'registration');
    ($this->limitedTo)($this->f->branch)()->post('/clinic/appointments', $book($elsewhere->id))->assertSessionHasErrors('patient_id');

    expect(Appointment::query()->count())->toBe(0);
});

test('no consultation is started on a merged record', function () {
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    ClinicEmployee::query()->whereKey($this->f->doctorA->id)->update(['user_id' => $user->id]);
    $this->patient->forceFill(['status' => PatientStatus::Merged, 'current_practitioner_id' => $this->f->doctorA->id])->save();

    $this->actingAs($user)->withSession($session)->post("/clinic/consultations/patients/{$this->patient->id}")->assertForbidden();

    $this->assertDatabaseCount('clinical_encounters', 0);
});

test('a booking for a new name on a known mobile does not reveal another branch’s patient', function () {
    $north = ($this->north)();
    $elsewhere = $this->f->patient('Farida', 'Contractor', ['phone' => '9899900011']);
    app(PatientBranchActivityRecorder::class)->record($this->f->clinic->id, $elsewhere->id, $north->id, now(), 'registration');

    ($this->limitedTo)($this->f->branch)()->post('/clinic/appointments', [
        'practitioner_id' => $this->f->doctorA->id, 'scheduled_at' => '2026-12-18 11:00:00', 'duration_minutes' => 30,
        'new_case' => ['name' => 'Someone Else', 'phone' => '9899900011'],
    ])->assertSessionHasErrors('new_case.phone');

    expect(session('errors')->first('new_case.phone'))->not->toContain('Farida')->not->toContain('Contractor');
});

test('a patient is assigned only to a doctor practising here now', function () {
    ClinicEmployee::query()->whereKey($this->f->doctorB->id)->update(['status' => 'inactive']);
    $reception = ($this->asRole)(ClinicRole::Receptionist);

    $reception()->post("/clinic/patients/{$this->patient->id}/transfer", ['to_practitioner_id' => $this->f->doctorB->id])
        ->assertSessionHasErrors('to_practitioner_id');
    $reception()->post("/clinic/patients/{$this->patient->id}/transfer", ['to_practitioner_id' => $this->f->doctorA->id])
        ->assertSessionHasNoErrors();

    expect($this->patient->fresh()->current_practitioner_id)->toBe($this->f->doctorA->id);
});

test('consents are not sent to billing, which has no such section', function () {
    ($this->asRole)(ClinicRole::Receptionist)()->getJson("/clinic/patients/{$this->patient->id}/consents")->assertOk();
    ($this->asRole)(ClinicRole::BillingStaff)()->getJson("/clinic/patients/{$this->patient->id}/consents")->assertForbidden();
});

test('registering with documents needs the right to file documents', function () {
    $reception = ($this->asRole)(ClinicRole::Receptionist);
    Role::findByName(ClinicRole::Receptionist->value, 'web')->revokePermissionTo('documents.manage');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $reception()->post('/clinic/patients', [
        'first_name' => 'Kiran', 'last_name' => 'Rao', 'gender' => 'female', 'phone' => '9811100022',
        'documents' => [UploadedFile::fake()->create('report.pdf', 20, 'application/pdf')],
    ])->assertForbidden();

    $this->assertDatabaseMissing('patients', ['phone' => '9811100022']);
});

test('look-alike records are offered to whoever may ask for a merge', function () {
    $twin = $this->f->patient('Meera', 'Iyyer', ['phone' => '9812345670']);
    app(PatientBranchActivityRecorder::class)->record($this->f->clinic->id, $twin->id, $this->f->branch->id, now(), 'registration');

    ($this->asRole)(ClinicRole::Receptionist)()->getJson("/clinic/patients/{$this->patient->id}/duplicates")->assertOk()
        ->assertJsonCount(1, 'matches')->assertJsonPath('matches.0.id', $twin->id);
    ($this->asRole)(ClinicRole::Doctor)()->getJson("/clinic/patients/{$this->patient->id}/duplicates")->assertForbidden();
});

test('the owner sees which record a merge keeps', function () {
    $twin = $this->f->patient('Meera', 'Iyyer');
    app(PatientBranchActivityRecorder::class)->record($this->f->clinic->id, $twin->id, $this->f->branch->id, now(), 'registration');
    ($this->asRole)(ClinicRole::Receptionist)()->post('/clinic/approvals', ($this->act)('patient.merge', $twin->id, ['survivor_patient_id' => $this->patient->id]))
        ->assertSessionHasNoErrors();

    ($this->asOwner)()->get('/clinic/approvals')->assertOk()
        ->assertInertia(fn ($page) => $page->where('requests.data.0.merge_into.name', 'Meera Iyer'));
});

test('the owner restores a deleted patient; nobody else sees the deleted list', function () {
    ($this->delete)();

    ($this->asRole)(ClinicRole::Receptionist)()->get('/clinic/patients/deleted')->assertForbidden();
    ($this->asOwner)()->get('/clinic/patients/deleted')->assertOk()
        ->assertInertia(fn ($page) => $page->component('ClinicPortal/Patients/Deleted', false)->where('patients.data.0.id', $this->patient->id)->where('patients.data.0.reason', 'Checked at the front desk today'));

    ($this->asOwner)()->post('/clinic/approvals/direct', ($this->act)('patient.restore', $this->patient->id))->assertSessionHasNoErrors();

    expect($this->patient->fresh()->status)->toBe(PatientStatus::Active)
        ->and(PatientTimelineEvent::query()->where('patient_id', $this->patient->id)->where('event_type', 'patient_restored')->exists())->toBeTrue()
        ->and(DeletionRequest::query()->where('action_type', 'patient.restore')->value('status'))->toBe(DeletionRequest::EXECUTED);
    ($this->asOwner)()->get("/clinic/patients/{$this->patient->id}")->assertOk();

    ($this->asOwner)()->post('/clinic/approvals/direct', ($this->act)('patient.restore', $this->patient->id))->assertSessionHasErrors('governance');
});

test('sharing a record opens it to another branch, once, and only for whoever may edit it', function () {
    $north = ($this->north)();
    $northDesk = ($this->limitedTo)($north);
    $northDesk()->get("/clinic/patients/{$this->patient->id}")->assertForbidden();

    ($this->asRole)(ClinicRole::Doctor)()->post("/clinic/patients/{$this->patient->id}/branches", ['branch_id' => $north->id])->assertForbidden();
    // The other branch cannot take the record for itself.
    $northDesk()->post("/clinic/patients/{$this->patient->id}/branches", ['branch_id' => $north->id])->assertForbidden();

    $reception = ($this->asRole)(ClinicRole::Receptionist);
    $reception()->post("/clinic/patients/{$this->patient->id}/branches", ['branch_id' => $north->id])->assertSessionHasNoErrors();
    $reception()->post("/clinic/patients/{$this->patient->id}/branches", ['branch_id' => $north->id])->assertSessionHasErrors('branch_id');

    expect(PatientBranchActivity::query()->where('patient_id', $this->patient->id)->where('branch_id', $north->id)->value('first_source'))->toBe('shared');
    $northDesk()->get("/clinic/patients/{$this->patient->id}")->assertOk();
});

test('a merge is undone while nothing new has been recorded on the record kept', function () {
    $twin = $this->f->patient('Meera', 'Iyyer');
    app(PatientBranchActivityRecorder::class)->record($this->f->clinic->id, $twin->id, $this->f->branch->id, now(), 'registration');
    $booking = $this->f->appointment($twin, $this->f->doctorA, now()->addDay());
    ($this->asOwner)()->post('/clinic/approvals/direct', ($this->act)('patient.merge', $twin->id, ['survivor_patient_id' => $this->patient->id]))->assertSessionHasNoErrors();
    expect(Appointment::find($booking->id)->patient_id)->toBe($this->patient->id);

    ($this->asOwner)()->getJson("/clinic/patients/{$this->patient->id}/merges")->assertOk()
        ->assertJsonPath('merges.0.source_id', $twin->id)->assertJsonPath('merges.0.blockers', []);
    ($this->asOwner)()->post('/clinic/approvals/direct', ($this->act)('patient.unmerge', $twin->id))->assertSessionHasNoErrors();

    expect($twin->fresh()->status)->toBe(PatientStatus::Active)
        ->and(Appointment::find($booking->id)->patient_id)->toBe($twin->id)
        ->and(PatientMerge::query()->value('reverted_at'))->not->toBeNull();

    // Separated once, the same two can be merged again.
    $this->travel(1)->minutes();
    ($this->asOwner)()->post('/clinic/approvals/direct', ($this->act)('patient.merge', $twin->id, ['survivor_patient_id' => $this->patient->id]))->assertSessionHasNoErrors();

    $this->travel(1)->minutes();
    $this->f->appointment($this->patient, $this->f->doctorA, now()->addDays(3));
    ($this->asOwner)()->post('/clinic/approvals/direct', ($this->act)('patient.unmerge', $twin->id))->assertSessionHasErrors('governance');
    expect($twin->fresh()->status)->toBe(PatientStatus::Merged);
});

test('two records are compared before a merge, under the member’s own privacy rules', function () {
    $twin = $this->f->patient('Meera', 'Iyyer', ['phone' => '9812345670']);
    app(PatientBranchActivityRecorder::class)->record($this->f->clinic->id, $twin->id, $this->f->branch->id, now(), 'registration');

    ($this->asRole)(ClinicRole::Receptionist)()->getJson("/clinic/patients/{$this->patient->id}/compare/{$twin->id}")->assertOk()
        ->assertJsonPath('records.0.id', $this->patient->id)->assertJsonPath('records.1.id', $twin->id)
        ->assertJsonPath('records.1.counts.Visits', 0);
    ($this->asRole)(ClinicRole::Doctor)()->getJson("/clinic/patients/{$this->patient->id}/compare/{$twin->id}")->assertForbidden();

    $foreign = ReceptionFixture::make('another-clinic')->patient();
    ($this->asOwner)()->getJson("/clinic/patients/{$this->patient->id}/compare/{$foreign->id}")->assertNotFound();
});

test('a share is withdrawn only while the branch has recorded nothing', function () {
    $north = ($this->north)();
    $reception = ($this->asRole)(ClinicRole::Receptionist);
    $reception()->post("/clinic/patients/{$this->patient->id}/branches", ['branch_id' => $north->id])->assertSessionHasNoErrors();
    $reception()->getJson("/clinic/patients/{$this->patient->id}/branches")->assertOk()->assertJsonPath('open.1.withdrawable', true);

    // The branch the patient was registered at is not a share.
    $reception()->delete("/clinic/patients/{$this->patient->id}/branches/{$this->f->branch->id}")->assertSessionHasErrors('branch_id');
    $reception()->delete("/clinic/patients/{$this->patient->id}/branches/{$north->id}")->assertSessionHasNoErrors();
    expect(PatientBranchActivity::query()->where('patient_id', $this->patient->id)->where('branch_id', $north->id)->exists())->toBeFalse();

    $reception()->post("/clinic/patients/{$this->patient->id}/branches", ['branch_id' => $north->id])->assertSessionHasNoErrors();
    Appointment::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $north->id, 'patient_id' => $this->patient->id, 'practitioner_id' => $this->f->doctorA->id, 'scheduled_at' => now()->addDay(), 'duration_minutes' => 15, 'status' => AppointmentStatus::Scheduled]);
    $reception()->delete("/clinic/patients/{$this->patient->id}/branches/{$north->id}")->assertSessionHasErrors('branch_id');
});

test('the directory figures count only what the member reaches', function () {
    $north = ($this->north)();
    $elsewhere = $this->f->patient('North', 'Only');
    app(PatientBranchActivityRecorder::class)->record($this->f->clinic->id, $elsewhere->id, $north->id, now(), 'registration');
    $figures = fn (Closure $as) => $as()->get('/clinic/patients', [
        'X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'ClinicPortal/Patients/Index', 'X-Inertia-Partial-Data' => 'figures',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ])->assertOk()->json('props.figures');

    expect($figures($this->asOwner)['total'])->toBe(2)
        ->and($figures(($this->limitedTo)($this->f->branch))['total'])->toBe(1);
});

test('the directory can be read by name or oldest first', function () {
    $later = $this->f->patient('Aarav', 'Shah');
    $later->forceFill(['created_at' => now()->addMinute()])->saveQuietly();
    $names = fn (string $sort) => collect(($this->asOwner)()->getJson("/clinic/patients/directory?view=all&sort={$sort}")->assertOk()->json('data'))->pluck('name')->all();

    expect($names('newest'))->toBe(['Aarav Shah', 'Meera Iyer'])
        ->and($names('oldest'))->toBe(['Meera Iyer', 'Aarav Shah'])
        ->and($names('name'))->toBe(['Aarav Shah', 'Meera Iyer']);
    ($this->asOwner)()->getJson('/clinic/patients/directory?sort=phone')->assertUnprocessable();
});
