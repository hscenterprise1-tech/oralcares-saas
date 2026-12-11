<?php

use App\ClinicRole;
use App\Models\ClinicEmployee;
use App\Models\ClinicTask;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ReceptionFixture;

beforeEach(function () {
    Storage::fake('private');
    $this->fx = ReceptionFixture::make('task-proof');
    [$this->desk, $this->deskSession] = $this->fx->memberWithRole(ClinicRole::Receptionist);
    $employee = ClinicEmployee::create([
        'clinic_id' => $this->fx->clinic->id, 'name' => 'Desk Person', 'status' => 'active',
        'user_id' => $this->desk->id, 'email' => 'desk@example.com',
    ]);
    $this->task = ClinicTask::query()->create([
        'clinic_id' => $this->fx->clinic->id, 'assigned_employee_id' => $employee->id, 'created_by' => $this->fx->owner->id,
        'title' => 'Clean the autoclave', 'priority' => 'normal', 'status' => ClinicTask::OPEN,
    ]);
    $this->paper = fn () => UploadedFile::fake()->createWithContent('done.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
});

it('lets the person doing a task attach proof that the owner can open', function () {
    $this->actingAs($this->desk)->withSession($this->deskSession)
        ->post(route('clinic.tasks.proof.store', $this->task->id), ['file' => ($this->paper)()])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($this->task->fresh()->proof_name)->toBe('done.pdf');

    $this->actingAs($this->fx->owner)->withSession($this->fx->session)
        ->get(route('clinic.tasks.proof.download', $this->task->id))
        ->assertOk()->assertDownload("task-{$this->task->id}-proof.pdf");
});

it('hides a task and its proof from staff it was not given to', function () {
    [$other, $session] = $this->fx->memberWithRole(ClinicRole::Receptionist);

    $this->actingAs($other)->withSession($session)
        ->post(route('clinic.tasks.proof.store', $this->task->id), ['file' => ($this->paper)()])
        ->assertNotFound();

    expect($this->task->fresh()->proof_path)->toBeNull();
});
