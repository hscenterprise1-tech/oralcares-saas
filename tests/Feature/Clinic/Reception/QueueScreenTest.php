<?php

use App\Models\ClinicQueue;
use App\Models\ClinicQueueItem;
use App\Models\PatientVisit;
use App\QueueItemStatus;
use App\Services\Reception\QueueScreen;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/**
 * The waiting-room TV: token numbers and doctors, opened without a login
 * through the branch's signed link, and nothing about who the patients are.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 11:00', 'Asia/Kolkata'));
    app()->instance('enforce_tenant_scope_in_tests', true);
    $this->f = ReceptionFixture::make('queue-screen');
    $this->queue = ClinicQueue::query()->withoutGlobalScopes()->create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'queue_date' => '2026-10-07', 'name' => 'Today',
    ]);
    $this->token = function (int $position, QueueItemStatus $status, int $minutesAgo, array $attributes = []): ClinicQueueItem {
        $patient = $this->f->patient('Secret', "Patient{$position}");
        $visit = PatientVisit::query()->withoutGlobalScopes()->create([
            'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $patient->id,
            'visit_date' => '2026-10-07', 'visit_status' => 'checked_in', 'queue_status' => 'waiting',
        ]);

        return ClinicQueueItem::query()->create($attributes + [
            'clinic_queue_id' => $this->queue->id, 'patient_visit_id' => $visit->id, 'doctor_id' => $this->f->doctorA->id,
            'position' => $position, 'status' => $status, 'checked_in_at' => ClinicClock::now()->subMinutes($minutesAgo),
        ]);
    };
    $this->url = fn () => app(QueueScreen::class)->url($this->f->branch);
});

test('anyone with the signed link sees who is going in and who is next, by token number only', function () {
    ($this->token)(1, QueueItemStatus::Completed, 90);
    ($this->token)(2, QueueItemStatus::InConsultation, 60);
    ($this->token)(3, QueueItemStatus::Called, 40, ['called_at' => ClinicClock::now()->subMinute()]);
    ($this->token)(5, QueueItemStatus::Waiting, 10);
    ($this->token)(4, QueueItemStatus::Waiting, 30);

    $this->get(($this->url)())->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Public/QueueScreen')
            ->where('clinic', $this->f->clinic->name)
            ->where('screen.now', [
                ['token' => 3, 'doctor' => 'Dr. Asha Mehta', 'called' => true, 'at' => ClinicClock::now()->subMinute()->getTimestamp(), 'floor' => null],
                ['token' => 2, 'doctor' => 'Dr. Asha Mehta', 'called' => false, 'at' => null, 'floor' => null],
            ])
            // Longest wait first.
            ->where('screen.next', [['token' => 4, 'doctor' => 'Dr. Asha Mehta'], ['token' => 5, 'doctor' => 'Dr. Asha Mehta']])
            ->where('screen.waiting', 2))
        ->assertDontSee('Secret');
});

test('the screen does not open without the signature, or with another branch\'s', function () {
    $other = ReceptionFixture::make('queue-screen-other');

    $this->get("/waiting-room/{$this->f->branch->id}")->assertForbidden();
    $this->get(str_replace("/waiting-room/{$this->f->branch->id}", "/waiting-room/{$other->branch->id}", ($this->url)()))->assertForbidden();
});

test('yesterday\'s tokens are not on today\'s screen', function () {
    ($this->token)(1, QueueItemStatus::Waiting, 10);
    $this->travelTo(CarbonImmutable::parse('2026-10-08 09:00', 'Asia/Kolkata'));

    $this->get(($this->url)())->assertInertia(fn (Assert $page) => $page->where('screen.now', [])->where('screen.next', [])->where('screen.waiting', 0));
});
