<?php

use App\BranchStatus;
use App\ClinicRole;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ClinicalEncounter;
use App\Models\ClinicEmployee;
use App\Models\ClinicQueueItem;
use App\Models\ClinicRoom;
use App\Models\OnboardingSession;
use App\Services\Onboarding\OnboardingContext;
use App\Services\Onboarding\Sections\ClinicalResourcesSection;
use App\Services\QueueRoutingService;
use App\Services\Reception\QueueCorrections;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;
use Tests\Support\TreatmentFixture;

/*
 * Rooms and floors are both optional. Three clinics must all work: one with
 * rooms (floor from the room), one with floors only (floor on the doctor),
 * and one with neither.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-06 10:00', 'Asia/Kolkata'));
    $this->t = TreatmentFixture::make();
    $this->f = $this->t->f;
    [$this->reception, $this->receptionSession] = $this->f->memberWithRole(ClinicRole::Receptionist);
    ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $this->reception->id, 'name' => 'Front Desk', 'email' => 'desk@example.com', 'status' => 'active']);
    [$this->dentistUser, $this->dentistSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->dentist = $this->f->doctor('Dr. Floor', $this->dentistUser);

    $this->rooms = fn (bool $on) => $this->f->clinic->update(['patient_flow_config' => ['rooms_enabled' => $on]]);
    $this->room = function (?string $floor, ?Branch $branch = null, string $name = 'Chair 1'): ClinicRoom {
        return ClinicRoom::create(['branch_id' => ($branch ?? $this->f->branch)->id, 'name' => $name, 'key' => str($name)->slug().'-'.fake()->unique()->numberBetween(1, 9999), 'type' => 'chair', 'floor' => $floor, 'is_active' => true]);
    };
    $this->doctorFloor = fn (string $floor, ?Branch $branch = null) => DB::table('clinic_employee_floors')->insert(['clinic_employee_id' => $this->dentist->id, 'branch_id' => ($branch ?? $this->f->branch)->id, 'floor' => $floor]);
    $this->asReception = fn () => $this->actingAs($this->reception)->withSession($this->receptionSession);
    $this->asDentist = fn () => $this->actingAs($this->dentistUser)->withSession($this->dentistSession);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $this->props = function ($as, string $url): array {
        $props = [];
        $as->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$props) {
            $props = $page->toArray()['props'];
        });

        return $props;
    };
    /** Check in at the desk, over HTTP, naming no room or floor. */
    $this->checkIn = function (array $extra = []): array {
        $patient = $this->f->patient(fake()->unique()->firstName(), 'Floor');
        $response = ($this->asReception)()->postJson('/clinic/reception/check-in', ['patient_id' => $patient->id, 'practitioner_id' => $this->dentist->id, ...$extra])->assertCreated();

        return [$response->json('check_in'), ClinicQueueItem::query()->latest('id')->firstOrFail()];
    };
    /** The same visit seen on every surface: desk row, doctor's queue, consultation header. */
    $this->surfaces = function (ClinicQueueItem $item): array {
        $desk = ($this->props)(($this->asReception)(), '/clinic/reception')['desk'];
        $today = ($this->props)(($this->asDentist)(), '/clinic/consultations')['today'];
        ($this->asDentist)()->post("/clinic/consultations/queue/{$item->id}")->assertRedirect();
        $encounter = ClinicalEncounter::query()->withoutGlobalScopes()->findOrFail($item->fresh()->encounter_id);

        return [
            'desk' => $desk['waiting'][0]['floor'],
            'doctor_queue' => $today['waiting'][0]['floor'],
            'consultation' => ($this->props)(($this->asDentist)(), "/clinic/consultations/{$encounter->id}")['encounter']['floor'],
        ];
    };
});

test('a room-based clinic derives the room and floor at check-in and shows the floor everywhere', function () {
    ($this->rooms)(true);
    $this->dentist->rooms()->attach(($this->room)('2')->id);

    [$checkIn, $item] = ($this->checkIn)();

    expect($checkIn)->toMatchArray(['room' => 'Chair 1', 'floor' => '2'])
        ->and($item->current_floor)->toBe('2')
        ->and(($this->surfaces)($item))->toBe(['desk' => '2', 'doctor_queue' => '2', 'consultation' => '2']);
});

test('a floor-only clinic shows the doctor\'s floor with no room at all', function () {
    ($this->doctorFloor)('First floor');

    [$checkIn, $item] = ($this->checkIn)();

    expect(ClinicRoom::count())->toBe(0)
        ->and($checkIn)->toMatchArray(['room' => null, 'floor' => 'First floor'])
        ->and($item->current_floor)->toBe('First floor')
        ->and(($this->surfaces)($item))->toBe(['desk' => 'First floor', 'doctor_queue' => 'First floor', 'consultation' => 'First floor']);
});

test('a clinic with neither rooms nor floors checks in, consults and shows nothing', function () {
    [$checkIn, $item] = ($this->checkIn)();

    expect($checkIn)->toMatchArray(['room' => null, 'floor' => null])
        ->and($item->current_floor)->toBeNull()
        ->and(($this->surfaces)($item))->toBe(['desk' => null, 'doctor_queue' => null, 'consultation' => null]);
});

test('a room without a floor works, and a switched-off room setting hides the room and its floor', function () {
    ($this->rooms)(true);
    $room = ($this->room)(null);
    $this->dentist->rooms()->attach($room->id);

    [$checkIn, $item] = ($this->checkIn)();
    expect($checkIn)->toMatchArray(['room' => 'Chair 1', 'floor' => null])->and($item->current_floor)->toBeNull();

    $room->update(['floor' => '3']);
    ($this->rooms)(false);
    [$checkIn, $item] = ($this->checkIn)();
    expect($checkIn)->toMatchArray(['room' => null, 'floor' => null])->and($item->current_floor)->toBeNull();
});

test('a booked room decides the floor, never the doctor\'s own floor beside another room', function () {
    ($this->rooms)(true);
    $this->dentist->rooms()->attach(($this->room)('1')->id);
    ($this->doctorFloor)('9');
    $booked = ($this->room)('4', name: 'Chair 4');
    $plain = ($this->room)(null, name: 'Chair 5');

    foreach ([[$booked, '4'], [$plain, null]] as [$room, $floor]) {
        $patient = $this->f->patient(fake()->unique()->firstName(), 'Booked');
        $appointment = $this->f->appointment($patient, $this->dentist, CarbonImmutable::now('Asia/Kolkata'));
        $appointment->update(['room_id' => $room->id]);

        ($this->asReception)()->postJson('/clinic/reception/check-in', ['appointment_id' => $appointment->id])->assertCreated()
            ->assertJsonPath('check_in.room', $room->name)->assertJsonPath('check_in.floor', $floor);
    }

    expect(Appointment::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and(ClinicQueueItem::query()->orderBy('id')->pluck('current_floor')->all())->toBe(['4', null]);
});

test('changing the doctor moves the floor with them, and clears it for a doctor with none', function () {
    ($this->doctorFloor)('2');
    [, $item] = ($this->checkIn)();
    $other = $this->f->doctor('Dr. Nowhere');

    app(QueueCorrections::class)->reassign($this->f->clinic, $this->f->branch, $item, $other, null);
    expect($item->fresh()->current_floor)->toBeNull();

    app(QueueCorrections::class)->reassign($this->f->clinic, $this->f->branch, $item->fresh(), $this->dentist, null);
    expect($item->fresh()->current_floor)->toBe('2');
});

test('a floor and room belong to one branch: another branch\'s are never used', function () {
    ($this->rooms)(true);
    $east = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'East', 'status' => BranchStatus::Active]);
    // With two branches a doctor must be placed to appear at one.
    $this->dentist->branches()->sync([$this->f->branch->id]);
    $this->dentist->rooms()->attach(($this->room)('7', $east)->id);
    ($this->doctorFloor)('8', $east);

    [$checkIn, $item] = ($this->checkIn)();

    expect($checkIn)->toMatchArray(['room' => null, 'floor' => null])->and($item->current_floor)->toBeNull();
});

test('the admin sets a room floor, then a doctor\'s floor and room, and can clear them', function () {
    $room = ($this->room)(null);
    ($this->asOwner)()->put("/clinic/admin/rooms/{$room->id}", ['branch_id' => $this->f->branch->id, 'name' => 'Chair 1', 'key' => $room->key, 'type' => 'chair', 'floor' => 'Ground floor'])->assertSessionHasNoErrors();
    expect($room->fresh()->floor)->toBe('Ground floor');

    $url = "/clinic/admin/doctor-places/{$this->dentist->id}";
    ($this->asOwner)()->put($url, ['branch_id' => $this->f->branch->id, 'floor' => '1', 'room_id' => $room->id])->assertSessionHasNoErrors();
    $places = collect(($this->props)(($this->asOwner)(), "/clinic/admin/branches/{$this->f->branch->id}")['doctorPlaces']);
    expect($places->firstWhere('id', $this->dentist->id))->toMatchArray(['floor' => '1', 'room_id' => $room->id]);

    ($this->asOwner)()->put($url, ['branch_id' => $this->f->branch->id, 'floor' => null, 'room_id' => null])->assertSessionHasNoErrors();
    expect(DB::table('clinic_employee_floors')->count())->toBe(0)
        ->and($this->dentist->rooms()->count())->toBe(0)
        // Setting a floor never limits where a doctor works.
        ->and($this->dentist->branches()->count())->toBe(0);
});

test('another clinic\'s doctor, branch or room cannot be placed, nor another branch\'s room', function () {
    $other = ReceptionFixture::make('other-floor-clinic');
    $foreignRoom = ($this->room)('5', $other->branch);
    $east = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'East', 'status' => BranchStatus::Active]);
    $eastRoom = ($this->room)('6', $east);
    $url = fn (ClinicEmployee $doctor) => "/clinic/admin/doctor-places/{$doctor->id}";

    ($this->asOwner)()->put($url($other->doctorA), ['branch_id' => $this->f->branch->id, 'floor' => '1'])->assertNotFound();
    ($this->asOwner)()->put($url($this->dentist), ['branch_id' => $other->branch->id, 'floor' => '1'])->assertSessionHasErrors('branch_id');
    ($this->asOwner)()->put($url($this->dentist), ['branch_id' => $this->f->branch->id, 'room_id' => $foreignRoom->id])->assertSessionHasErrors('room_id');
    ($this->asOwner)()->put($url($this->dentist), ['branch_id' => $this->f->branch->id, 'room_id' => $eastRoom->id])->assertSessionHasErrors('room_id');
    ($this->asReception)()->put($url($this->dentist), ['branch_id' => $this->f->branch->id, 'floor' => '1'])->assertForbidden();

    expect(DB::table('clinic_employee_floors')->count())->toBe(0)->and($this->dentist->rooms()->count())->toBe(0);
});

test('floors are a Dental feature: a physiotherapy-only clinic is offered none', function () {
    ($this->doctorFloor)('2');
    $this->f->clinic->update(['specialties' => ['physiotherapy']]);
    $routing = app(QueueRoutingService::class);

    expect($routing->floorsOffered($this->f->clinic->fresh()))->toBeFalse()
        ->and($routing->placements($this->f->clinic->fresh(), $this->f->branch, [$this->dentist->id])->get($this->dentist->id)['floor'])->toBeNull();
});

test('dental onboarding does not force chairs; other templates are unchanged', function () {
    $section = app(ClinicalResourcesSection::class);
    $context = fn (string $type) => new OnboardingContext(new OnboardingSession, $this->f->clinic, null, null, null, ['resource' => ['type' => $type]]);

    expect($section->required($context('chair')))->toBeFalse()
        ->and($section->rules($context('chair'))['count'])->toContain('min:0')
        ->and($section->required($context('treatment_bed')))->toBeTrue()
        ->and($section->rules($context('treatment_bed'))['count'])->toContain('min:1');
});
