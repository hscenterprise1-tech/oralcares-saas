<?php

use App\ClinicRole;
use App\Models\ClinicExpense;
use App\Models\LabOrder;
use App\Models\Notification;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/**
 * The lab page: every case with a dental lab by where it is, what the lab
 * charges paid into Expenses once, and the patient told when the work arrives.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-22 11:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('lab-page');
    $this->f->clinic->update(['specialties' => ['dental']]);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $this->labCase = fn (string $status, array $attributes = []) => LabOrder::query()->withoutGlobalScopes()->forceCreate([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $this->f->patient()->id,
        'requesting_doctor_id' => $this->f->doctorA->id, 'lab_order_number' => 'LAB-'.fake()->unique()->numerify('######'),
        'restoration' => 'Crown', 'requested_teeth' => [36], 'status' => $status, ...$attributes,
    ]);
    $this->page = function (): array {
        $props = [];
        ($this->asOwner)()->get('/clinic/lab')->assertOk()->assertInertia(function (Assert $page) use (&$props) {
            $props = $page->component('ClinicPortal/Lab/Index', false)->toArray()['props'];
        });

        return $props;
    };
});

test('every open case is listed by where it is, with the late ones flagged', function () {
    $draft = ($this->labCase)('draft');
    $late = ($this->labCase)('requested', ['delivery_due_date' => '2026-10-20']);
    $arrived = ($this->labCase)('delivered', ['delivery_due_date' => '2026-10-20']);
    $fitted = ($this->labCase)('completed');
    ($this->labCase)('cancelled');

    $cases = collect(($this->page)()['cases'])->keyBy('id');

    expect($cases->keys()->sort()->values()->all())->toBe([$draft->id, $late->id, $arrived->id, $fitted->id])
        ->and($cases->map(fn (array $case) => $case['stage'])->all())->toEqual([$draft->id => 'to_send', $late->id => 'at_lab', $arrived->id => 'to_fit', $fitted->id => 'done'])
        ->and($cases[$late->id]['late_days'])->toBe(2)
        // Once it has arrived it is no longer late.
        ->and($cases[$arrived->id]['late_days'])->toBe(0);
});

test('what the lab charges is owed until it is paid into Expenses, and only once', function () {
    $case = ($this->labCase)('delivered');
    ($this->asOwner)()->put("/clinic/lab/{$case->id}", ['laboratory_name' => 'SmileLab', 'lab_charge' => 2500])->assertSessionHasNoErrors();
    expect(($this->page)()['owed'])->toEqual(['amount' => 2500, 'ids' => [$case->id]]);

    ($this->asOwner)()->post("/clinic/lab/{$case->id}/paid", ['payment_method' => 'upi'])->assertSessionHasNoErrors();
    ($this->asOwner)()->post("/clinic/lab/{$case->id}/paid", ['payment_method' => 'upi'])->assertSessionHasErrors('payment_method');

    $expense = ClinicExpense::query()->withoutGlobalScopes()->sole();
    expect($expense->amount)->toEqual(2500)
        ->and($expense->status)->toBe(ClinicExpense::PENDING)
        ->and($expense->notes)->toBe('Paid to SmileLab')
        ->and(($this->page)()['owed']['amount'])->toEqual(0);
    // The amount cannot drift away from the expense that paid it.
    ($this->asOwner)()->put("/clinic/lab/{$case->id}", ['lab_charge' => 9000])->assertSessionHasErrors('lab_charge');
});

test('an unpaid bill stays on the page however long ago the work was fitted', function () {
    $unpaid = ($this->labCase)('completed', ['lab_charge' => 900, 'updated_at' => now()->subDays(90)]);
    ($this->labCase)('completed', ['updated_at' => now()->subDays(90)]);

    $page = ($this->page)();

    expect(array_column($page['cases'], 'id'))->toBe([$unpaid->id])
        ->and($page['owed']['ids'])->toBe([$unpaid->id]);
});

test('the desk can say which lab and when, but only whoever handles expenses can pay it', function () {
    $case = ($this->labCase)('requested', ['lab_charge' => 1800]);
    [$desk, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $asDesk = fn () => $this->actingAs($desk)->withSession($session);

    $asDesk()->put("/clinic/lab/{$case->id}", ['laboratory_name' => 'SmileLab', 'delivery_due_date' => '2026-10-28'])->assertSessionHasNoErrors();
    $asDesk()->post("/clinic/lab/{$case->id}/paid", ['payment_method' => 'cash'])->assertForbidden();

    expect($case->fresh()->laboratory_name)->toBe('SmileLab')
        ->and(ClinicExpense::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('another clinic\'s case cannot be changed', function () {
    $other = ReceptionFixture::make('other-lab-page');
    $theirs = LabOrder::query()->withoutGlobalScopes()->forceCreate([
        'clinic_id' => $other->clinic->id, 'branch_id' => $other->branch->id, 'patient_id' => $other->patient()->id, 'lab_order_number' => 'LAB-OTHER', 'status' => 'requested',
    ]);

    ($this->asOwner)()->put("/clinic/lab/{$theirs->id}", ['laboratory_name' => 'Mine'])->assertNotFound();

    expect($theirs->fresh()->laboratory_name)->toBeNull();
});

test('a clinic that does not do dentistry has no lab page', function () {
    $this->f->clinic->update(['specialties' => ['physiotherapy']]);

    ($this->asOwner)()->get('/clinic/lab')->assertForbidden();
});

test('the patient is told once when their work arrives', function () {
    $case = ($this->labCase)('requested');

    ($this->asOwner)()->post(route('clinic.patients.dental.lab.step', [$case->patient_id, $case->id, 'receive']))->assertSessionHasNoErrors();

    $message = Notification::query()->where('event_key', 'lab_ready:'.$case->id.':20261022')->sole();
    expect($message->recipient_id)->toBe($case->patient_id);
});
