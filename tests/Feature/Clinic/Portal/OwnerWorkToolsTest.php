<?php

use App\ClinicRole;
use App\Contracts\MalwareScannerInterface;
use App\Models\ClinicalProcedure;
use App\Models\ClinicDocument;
use App\Models\ClinicEmployee;
use App\Models\ClinicTask;
use App\Models\ClinicWhatsAppMessage;
use App\Models\Notification;
use App\Models\NotificationTemplate;
use App\Models\TreatmentPlan;
use App\Models\TreatmentRecord;
use App\Services\Patient\ClinicWorkAlerts;
use App\Services\Patient\PatientAutomation;
use App\Services\Security\Malware\FakeMalwareScanner;
use App\Shared\Notification\Models\EnterpriseNotification;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/**
 * The owner's working tools: staff tasks, the list of patient messages, the
 * clinic's document library and a recall time per treatment.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('work-tools');
    $this->other = ReceptionFixture::make('work-tools-other');
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
    $this->staff = function (ClinicRole $role, string $name = 'Ritu Desk'): array {
        [$user, $session] = $this->f->memberWithRole($role);
        $employee = ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'name' => $name, 'status' => 'active', 'user_id' => $user->id, 'email' => "{$user->id}@example.com"]);

        return [$user, $session, $employee];
    };
    $this->props = function ($request, string $url): array {
        $props = [];
        $request->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$props) {
            $props = $page->toArray()['props'];
        });

        return $props;
    };
});

test('a task reaches the person it is given to, who finishes it; nobody else sees it', function () {
    [$desk, $deskSession, $employee] = ($this->staff)(ClinicRole::Receptionist);
    [$nurse, $nurseSession] = ($this->staff)(ClinicRole::Receptionist, 'Someone Else');

    ($this->asOwner)()->post('/clinic/tasks', ['title' => 'Call the lab', 'priority' => 'urgent', 'due_on' => '2026-10-19', 'assigned_employee_id' => $employee->id])
        ->assertSessionHasNoErrors();
    $task = ClinicTask::withoutGlobalScopes()->sole();

    expect(EnterpriseNotification::query()->where('notifiable_id', $desk->id)->where('data->metadata->event_key', "task_assigned:{$task->id}:{$employee->id}")->exists())->toBeTrue();
    expect(($this->props)($this->actingAs($desk)->withSession($deskSession), '/clinic/tasks?view=overdue')['tasks']['data'][0]['title'])->toBe('Call the lab');
    expect(($this->props)($this->actingAs($nurse)->withSession($nurseSession), '/clinic/tasks')['tasks']['total'])->toBe(0);

    $this->actingAs($nurse)->withSession($nurseSession)->put("/clinic/tasks/{$task->id}/status", ['status' => 'done'])->assertNotFound();
    // The person doing it may finish it, not drop it.
    $this->actingAs($desk)->withSession($deskSession)->put("/clinic/tasks/{$task->id}/status", ['status' => 'cancelled'])->assertForbidden();
    $this->actingAs($desk)->withSession($deskSession)->put("/clinic/tasks/{$task->id}/status", ['status' => 'done'])->assertSessionHasNoErrors();

    expect($task->fresh())->status->toBe(ClinicTask::DONE)->completed_by->toBe($desk->id);
});

test('staff who do not manage the team can only write tasks for themselves', function () {
    [$desk, $session, $employee] = ($this->staff)(ClinicRole::Receptionist);

    $this->actingAs($desk)->withSession($session)->post('/clinic/tasks', ['title' => 'Order gloves', 'priority' => 'normal', 'assigned_employee_id' => $this->f->doctorA->id])
        ->assertSessionHasNoErrors();

    expect(ClinicTask::withoutGlobalScopes()->sole()->assigned_employee_id)->toBe($employee->id);
});

test('a task cannot go to another clinic’s staff or name another clinic’s patient', function () {
    $theirPatient = $this->other->patient();

    ($this->asOwner)()->post('/clinic/tasks', ['title' => 'x', 'priority' => 'normal', 'assigned_employee_id' => $this->other->doctorA->id])
        ->assertSessionHasErrors('assigned_employee_id');
    ($this->asOwner)()->post('/clinic/tasks', ['title' => 'x', 'priority' => 'normal', 'patient_uhid' => $theirPatient->uhid])
        ->assertSessionHasErrors('patient_uhid');

    expect(ClinicTask::withoutGlobalScopes()->count())->toBe(0);
});

test('messages are listed by whether they reached the patient, this clinic’s only', function () {
    $message = function (ReceptionFixture $fixture, string $status, array $more = []): Notification {
        $template = NotificationTemplate::withoutGlobalScopes()->firstOrCreate(['clinic_id' => $fixture->clinic->id, 'code' => 'appointment_confirmed'], ['name' => 'Appointment confirmation', 'content' => 'Hello {{patient}}']);

        return Notification::create($more + ['clinic_id' => $fixture->clinic->id, 'recipient_type' => 'patient', 'recipient_id' => $fixture->patient('Anil', 'Rao')->id, 'channel' => 'whatsapp', 'status' => $status, 'notification_template_id' => $template->id, 'metadata' => ['placeholders' => ['patient' => 'Anil']]]);
    };
    $skipped = $message($this->f, 'skipped', ['failed_reason' => 'The patient has not agreed to WhatsApp messages.']);
    $message($this->f, 'pending');
    $message($this->f, 'sent');
    $message($this->other, 'failed');

    $page = ($this->props)(($this->asOwner)(), '/clinic/messages');
    expect($page['counts'])->toBe(['failed' => 1, 'waiting' => 1, 'sent' => 1])
        ->and($page['messages']['data'][0])->toMatchArray(['id' => $skipped->id, 'text' => 'Hello Anil', 'can_retry' => false])
        ->and($page['messages']['data'][0]['manual_url'])->toStartWith('https://wa.me/91');

    // Only a delivery WhatsApp refused can be sent again.
    ($this->asOwner)()->post("/clinic/messages/{$skipped->id}/retry")->assertSessionHas('error');
    expect(ClinicWhatsAppMessage::withoutGlobalScopes()->count())->toBe(0);

    [$doctor, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->actingAs($doctor)->withSession($session)->get('/clinic/messages')->assertForbidden();
});

test('the owner keeps documents; staff see only the ones shared with them', function () {
    Storage::fake('private');
    Storage::fake('quarantine');
    app()->instance(MalwareScannerInterface::class, new FakeMalwareScanner);
    $upload = fn (string $title, bool $shared, ?string $expires = null) => ($this->asOwner)()->post('/clinic/documents', [
        'title' => $title, 'category' => 'licence', 'staff_visible' => $shared, 'expires_on' => $expires,
        'file' => UploadedFile::fake()->createWithContent('paper.pdf', '%PDF-1.4 clean'),
    ])->assertSessionHasNoErrors();

    $upload('Registration', false, '2026-11-01');
    $upload('Leave rules', true);
    [$private, $shared] = ClinicDocument::withoutGlobalScopes()->orderBy('id')->get()->all();
    Storage::disk('private')->assertExists($private->file_path);

    [$desk, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $asDesk = fn () => $this->actingAs($desk)->withSession($session);
    expect(collect(($this->props)($asDesk(), '/clinic/documents')['documents']['data'])->pluck('title')->all())->toBe(['Leave rules']);
    $asDesk()->get("/clinic/documents/{$private->id}/download")->assertNotFound();
    $asDesk()->get("/clinic/documents/{$shared->id}/download")->assertOk();
    $asDesk()->delete("/clinic/documents/{$shared->id}")->assertForbidden();

    // The owner is told once that the registration is about to run out.
    $alerts = app(ClinicWorkAlerts::class);
    expect($alerts->expiringDocuments($this->f->clinic))->toBe(1)
        ->and($alerts->expiringDocuments($this->f->clinic))->toBe(0);
});

test('an infected file never enters the document library', function () {
    Storage::fake('private');
    Storage::fake('quarantine');
    app()->instance(MalwareScannerInterface::class, new FakeMalwareScanner);

    ($this->asOwner)()->post('/clinic/documents', ['title' => 'Bad', 'category' => 'other', 'file' => UploadedFile::fake()->createWithContent('bad.pdf', FakeMalwareScanner::TEST_MARKER)])
        ->assertSessionHasErrors('file');

    expect(ClinicDocument::withoutGlobalScopes()->count())->toBe(0);
});

test('a treatment with its own recall time brings the check-up forward', function () {
    $service = fn (string $code) => ClinicalProcedure::create(['clinic_id' => $this->f->clinic->id, 'code' => $code, 'name' => $code, 'category' => 'General', 'is_active' => true]);
    $implant = $service('IMPLANT');
    $whitening = $service('WHITEN');
    $this->f->clinic->update(['communication_config' => ['recall_months' => 6, 'recall_rules' => [
        ['procedure_id' => $implant->id, 'months' => 3], ['procedure_id' => $whitening->id, 'months' => 0],
    ]]]);
    $recall = function (ClinicalProcedure ...$done): ?string {
        $patient = $this->f->patient('Meera', 'Iyer');
        $plan = TreatmentPlan::withoutGlobalScopes()->create(['clinic_id' => $this->f->clinic->id, 'patient_id' => $patient->id, 'title' => 'Plan', 'status' => TreatmentPlan::COMPLETED]);
        foreach ($done as $procedure) {
            TreatmentRecord::withoutGlobalScopes()->create(['clinic_id' => $this->f->clinic->id, 'patient_id' => $patient->id, 'treatment_plan_id' => $plan->id, 'clinical_procedure_id' => $procedure->id, 'code' => $procedure->code, 'description' => $procedure->name, 'status' => 'completed']);
        }

        return app(PatientAutomation::class)->scheduleRecall($plan)?->due_on->toDateString();
    };

    expect($recall($implant, $service('FILL')))->toBe('2027-01-20')
        ->and($recall($service('SCALE')))->toBe('2027-04-20')
        ->and($recall($whitening))->toBeNull();
});

test('the owner saves recall rules for this clinic’s treatments only', function () {
    $own = ClinicalProcedure::create(['clinic_id' => $this->f->clinic->id, 'code' => 'A', 'name' => 'Implant', 'category' => 'General', 'is_active' => true]);
    $theirs = ClinicalProcedure::create(['clinic_id' => $this->other->clinic->id, 'code' => 'B', 'name' => 'Other', 'category' => 'General', 'is_active' => true]);
    $save = fn (int $id) => ($this->asOwner)()->put('/clinic/admin/settings/automation', [
        'auto_no_show' => true, 'no_show_after_minutes' => 30, 'recall_months' => 6, 'recall_rules' => [['procedure_id' => $id, 'months' => 3]],
    ]);

    $save($theirs->id)->assertSessionHasErrors('recall_rules.0.procedure_id');
    $save($own->id)->assertSessionHasNoErrors();

    expect(app(PatientAutomation::class)->recallRules($this->f->clinic->fresh()))->toBe([$own->id => 3]);
});
