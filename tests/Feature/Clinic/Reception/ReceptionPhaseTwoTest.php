<?php

use App\ClinicRole;
use App\Models\Branch;
use App\Models\ClinicMembership;
use App\Models\ClinicQueueItem;
use App\Models\SecurityAuditLog;
use App\Services\Reception\FrontDesk;
use App\Services\Reception\QueueScreen;
use App\Services\Reception\ReceptionCheckIn;
use App\VisitPriority;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * The Queue page's doctor view, order and actions; queue audit; and two branch isolation rules of the desk.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 09:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('reception-two');
    [$this->desk, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $this->asDesk = fn () => $this->actingAs($this->desk)->withSession($session);
    $this->checkIn = fn (string $name, $doctor, VisitPriority $priority = VisitPriority::Normal): ClinicQueueItem => app(ReceptionCheckIn::class)
        ->checkIn($this->f->clinic, $this->f->branch, $this->f->patient($name, 'Test'), null, $doctor, $priority);
});

test('the queue is narrowed by doctor and keeps emergencies first, with the same counts', function () {
    ($this->checkIn)('Anil', $this->f->doctorA);
    ($this->checkIn)('Bina', $this->f->doctorB);
    ($this->checkIn)('Chetan', $this->f->doctorA, VisitPriority::Emergency);

    ($this->asDesk)()->get(route('clinic.queue', ['doctor' => $this->f->doctorA->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('page.data', 2)
        ->where('page.data.0.patient.name', 'Chetan Test')
        ->where('page.data.1.patient.name', 'Anil Test')
        ->where('tabs.0.count', 2)
        ->has('doctors'));
});

test('the next page of a long list continues where the first ended', function (string $list) {
    foreach (['Anil', 'Bina', 'Chetan'] as $name) {
        $item = ($this->checkIn)($name, $this->f->doctorA, $name === 'Chetan' ? VisitPriority::Urgent : VisitPriority::Normal);
        if ($list === 'not_present') {
            $item->update(['status' => 'skipped']);
        }
    }
    $desk = app(FrontDesk::class);

    $first = $desk->page($this->f->clinic, $this->f->branch, $this->desk, $list, null, 2);
    $second = $desk->page($this->f->clinic, $this->f->branch, $this->desk, $list, $first['next_cursor'], 2);

    expect([...$first['data'], ...$second['data']])->toHaveCount(3)
        ->and(collect([...$first['data'], ...$second['data']])->pluck('id')->unique())->toHaveCount(3);
})->with(['waiting', 'not_present']);

test('a call is written to the security audit with who made it and no patient name', function () {
    $item = ($this->checkIn)('Anil', $this->f->doctorA);

    ($this->asDesk)()->patch(route('clinic.reception.queue.status', $item), ['action' => 'call'])->assertSessionHasNoErrors();

    $entry = SecurityAuditLog::query()->where('event', 'queue.call')->sole();
    expect($entry->actor_user_id)->toBe($this->desk->id)->and(json_encode($entry->context))->not->toContain('Anil');
});

test('the waiting-room screen is told when a patient is called again', function () {
    $item = ($this->checkIn)('Anil', $this->f->doctorA);
    ($this->asDesk)()->patch(route('clinic.reception.queue.status', $item), ['action' => 'call']);
    $first = app(QueueScreen::class)->today($this->f->clinic, $this->f->branch)['now'][0];

    $this->travel(2)->minutes();
    ($this->asDesk)()->patch(route('clinic.reception.queue.status', $item), ['action' => 'recall']);
    $second = app(QueueScreen::class)->today($this->f->clinic, $this->f->branch)['now'][0];

    expect($second['at'])->toBeGreaterThan($first['at'])->and(array_keys($second))->toBe(['token', 'doctor', 'called', 'at', 'floor']);
});

test('a booking made at another branch cannot be checked in here', function () {
    $other = Branch::create(['clinic_id' => $this->f->clinic->id, 'organization_id' => $this->f->branch->organization_id, 'name' => 'Second', 'slug' => 'second', 'code' => 'B2', 'status' => 'active']);
    $patient = $this->f->patient('Dev', 'Test');
    $appointment = $this->f->appointment($patient, $this->f->doctorA, CarbonImmutable::parse('2026-10-07 11:00'));
    $appointment->update(['branch_id' => $other->id]);

    expect(fn () => app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $patient, $appointment))
        ->toThrow(ValidationException::class, 'This appointment is booked at another branch.');
    expect($appointment->fresh()->status->value)->not->toBe('checked_in');
});

test('a doctor does not open the desk or its queue', function () {
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->f->doctor('Dr. Meera', $user);

    foreach (['clinic.reception', 'clinic.queue'] as $route) {
        $this->actingAs($user)->withSession($session)->get(route($route))->assertForbidden();
    }
});

test('a member limited to one branch does not find another branch\'s patient in Repeat Case search', function () {
    $other = Branch::create(['clinic_id' => $this->f->clinic->id, 'organization_id' => $this->f->branch->organization_id, 'name' => 'Second', 'slug' => 'second', 'code' => 'B2', 'status' => 'active']);
    $patient = $this->f->patient('Zarina', 'Sheikh', ['phone' => '9812340001']);
    DB::table('patient_branch_activity')->where('patient_id', $patient->id)->delete();
    DB::table('patient_branch_activity')->insert(['clinic_id' => $this->f->clinic->id, 'branch_id' => $other->id, 'patient_id' => $patient->id, 'first_source' => 'registration', 'first_seen_at' => now(), 'last_seen_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $membership = ClinicMembership::query()->where('user_id', $this->desk->id)->sole();
    $membership->update(['has_all_branches_access' => false]);
    $membership->assignedBranches()->syncWithoutDetaching([$this->f->branch->id]);

    ($this->asDesk)()->getJson(route('clinic.reception.check-in.search', ['q' => 'Zarina']))->assertOk()->assertExactJson(['patients' => []]);
});

test('the queue is narrowed by floor and by a doctor\'s room', function () {
    $first = ($this->checkIn)('Anil', $this->f->doctorA);
    ($this->checkIn)('Bina', $this->f->doctorB);
    $first->update(['current_floor' => '2']);

    ($this->asDesk)()->get(route('clinic.queue', ['floor' => '2']))->assertInertia(fn (Assert $page) => $page
        ->has('page.data', 1)->where('page.data.0.patient.name', 'Anil Test')->where('places.floors', ['2']));
    ($this->asDesk)()->get(route('clinic.queue', ['room' => 'No such room']))->assertInertia(fn (Assert $page) => $page->has('page.data', 0));
});
