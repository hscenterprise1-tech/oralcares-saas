<?php

use App\ClinicRole;
use App\Models\PatientFollowUp;
use App\Models\PatientFollowUpCall;
use App\Shared\Notification\Models\EnterpriseNotification;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/**
 * Calls about a follow-up: each is kept with how it went, the list shows the
 * latest, and two in a row with no answer put it in front of the front desk.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('fu-calls');
    [$this->desk, $this->deskSession] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $this->asDesk = fn () => $this->actingAs($this->desk)->withSession($this->deskSession);
    $this->followUp = fn (array $attributes = [], ?ReceptionFixture $fixture = null) => PatientFollowUp::query()->withoutGlobalScopes()->create($attributes + [
        'clinic_id' => ($fixture ?? $this->f)->clinic->id, 'branch_id' => ($fixture ?? $this->f)->branch->id,
        'patient_id' => ($fixture ?? $this->f)->patient('Ravi', 'Kumar')->id, 'due_on' => '2026-10-01', 'status' => PatientFollowUp::DUE,
    ]);
    $this->call = fn (PatientFollowUp $followUp, string $outcome, ?string $note = null) => ($this->asDesk)()
        ->post("/clinic/follow-ups/{$followUp->id}/calls", ['outcome' => $outcome, 'note' => $note]);
    $this->alertsFor = fn (PatientFollowUp $followUp) => EnterpriseNotification::query()
        ->where('notifiable_id', $this->desk->id)->where('data->metadata->event_key', "follow_up_unanswered:{$followUp->id}")->get();
});

test('a call is kept with how it went, and the list shows the latest one', function () {
    $followUp = ($this->followUp)();

    ($this->call)($followUp, 'no_answer')->assertSessionHasNoErrors();
    ($this->call)($followUp, 'will_come', 'Coming on Monday')->assertSessionHasNoErrors();

    expect(PatientFollowUpCall::query()->withoutGlobalScopes()->where('follow_up_id', $followUp->id)->orderBy('id')->pluck('outcome')->all())
        ->toBe(['no_answer', 'will_come']);

    ($this->asDesk)()->get('/clinic/follow-ups?mine=0')->assertInertia(fn (Assert $page) => $page
        ->where('followUps.data.0.last_call.label', 'Will come')
        ->where('followUps.data.0.last_call.note', 'Coming on Monday')
        ->where('followUps.data.0.last_call.on', '2026-10-07')
        ->where('followUps.data.0.last_call.by', $this->desk->name)
        ->where('followUps.data.0.unanswered_calls', 0));
});

test('two unanswered calls in a row raise the priority and tell the front desk once', function () {
    $followUp = ($this->followUp)();

    ($this->call)($followUp, 'no_answer');
    expect($followUp->fresh()->priorityLabel())->toBe('normal')
        ->and(($this->alertsFor)($followUp))->toHaveCount(0);

    ($this->call)($followUp, 'no_answer');
    ($this->call)($followUp, 'no_answer');

    expect($followUp->fresh()->priorityLabel())->toBe('high')
        ->and(($this->alertsFor)($followUp))->toHaveCount(1)
        ->and(($this->alertsFor)($followUp)->first()->data['title'])->toBe('Ravi Kumar is not answering');
    ($this->asDesk)()->get('/clinic/follow-ups?mine=0')->assertInertia(fn (Assert $page) => $page->where('followUps.data.0.unanswered_calls', 3));
});

test('an answered call breaks the run', function () {
    $followUp = ($this->followUp)();

    ($this->call)($followUp, 'no_answer');
    ($this->call)($followUp, 'call_later');
    ($this->call)($followUp, 'no_answer');

    expect($followUp->fresh()->priorityLabel())->toBe('normal')
        ->and(($this->alertsFor)($followUp))->toHaveCount(0);
});

test('an urgent follow-up stays urgent when nobody answers', function () {
    $followUp = ($this->followUp)(['priority' => PatientFollowUp::PRIORITIES['urgent']]);

    ($this->call)($followUp, 'no_answer');
    ($this->call)($followUp, 'no_answer');

    expect($followUp->fresh()->priorityLabel())->toBe('urgent');
});

test('a call needs an outcome from the list and an open follow-up', function () {
    $open = ($this->followUp)();
    $closed = ($this->followUp)(['status' => PatientFollowUp::COMPLETED]);

    ($this->call)($open, 'shouted')->assertSessionHasErrors('outcome');
    ($this->call)($closed, 'will_come')->assertSessionHasErrors('follow_up');

    expect(PatientFollowUpCall::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('another clinic\'s follow-up cannot be called, and billing staff cannot log calls', function () {
    $theirs = ($this->followUp)([], ReceptionFixture::make('fu-calls-other'));
    $ours = ($this->followUp)();

    ($this->call)($theirs, 'will_come')->assertNotFound();

    [$billing, $session] = $this->f->memberWithRole(ClinicRole::BillingStaff);
    $this->actingAs($billing)->withSession($session)->post("/clinic/follow-ups/{$ours->id}/calls", ['outcome' => 'will_come'])->assertForbidden();

    expect(PatientFollowUpCall::query()->withoutGlobalScopes()->count())->toBe(0);
});
