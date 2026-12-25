<?php

use App\BranchStatus;
use App\ClinicRole;
use App\Models\Branch;
use App\Models\ClinicHoliday;
use App\Models\ClinicOperatingHour;
use App\Models\ClinicRoom;
use App\Models\CompanySubscription;
use App\Models\OrganizationSetting;
use App\Services\AppointmentConflictService;
use App\Services\Appointments\AppointmentAvailabilityService;
use App\Services\Appointments\AppointmentSettingsService;
use App\Services\Clinic\BranchLayout;
use App\Services\ClinicContext;
use App\Services\QueueRoutingService;
use App\Services\Reception\PatientFlowConfigService;
use App\VisitPriority;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * Clinic profile, branches, floors, rooms, hours, queue and holidays: who may
 * change them, what is refused, and that history survives.
 *
 * The clock is frozen on Monday 28 Sep 2026, 10:00 clinic time.
 */
beforeEach(function () {
    Storage::fake('public');
    $this->travelTo(CarbonImmutable::parse('2026-09-28 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('layout-clinic');
    CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id]);
    $this->east = Branch::factory()->create([
        'clinic_id' => $this->f->clinic->id, 'organization_id' => $this->f->clinic->organization_id, 'name' => 'East', 'is_main' => false, 'status' => BranchStatus::Active,
    ]);
    // A clinic admin assigned to the main branch only: the branch manager's position.
    [$this->manager, $this->managerSession] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    $this->f->clinic->memberships()->where('user_id', $this->manager->id)->update(['has_all_branches_access' => false]);
    $membershipId = $this->managerSession[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID];
    DB::table('branch_clinic_membership')->where('clinic_membership_id', $membershipId)->delete();
    DB::table('branch_clinic_membership')->insert(['clinic_membership_id' => $membershipId, 'branch_id' => $this->f->branch->id, 'clinic_id' => $this->f->clinic->id]);

    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $this->asManager = fn () => $this->actingAs($this->manager)->withSession($this->managerSession);
    $this->room = fn (Branch $branch, array $a = []) => ClinicRoom::create([
        'branch_id' => $branch->id, 'name' => 'Chair 1', 'key' => 'chair-'.fake()->unique()->numberBetween(1, 99999), 'type' => 'chair', 'is_active' => true, ...$a,
    ]);
    $this->payload = fn (Branch $branch, array $a = []) => [
        'name' => $branch->name, 'slug' => $branch->slug, 'status' => $branch->status->value, 'is_main' => $branch->is_main, ...$a,
    ];
});

test('the clinic profile saves with only a name required, and rejects bad values', function () {
    ($this->asOwner)()->put(route('admin.profile.update'), ['name' => 'Smile Studio'])->assertSessionHasNoErrors();
    expect($this->f->clinic->fresh()->name)->toBe('Smile Studio');

    ($this->asOwner)()->put(route('admin.profile.update'), [
        'name' => 'Smile Studio', 'contact_email' => 'hello@example.com', 'contact_phone' => '+91 98765 43210', 'website' => 'https://smile.example',
        'city' => 'Pune', 'pincode' => '411001', 'gstin' => '27ABCDE1234F1Z5', 'logo' => UploadedFile::fake()->create('logo.png', 20, 'image/png'),
    ])->assertSessionHasNoErrors();

    $clinic = $this->f->clinic->fresh();
    Storage::disk('public')->assertExists($clinic->logo_path);
    expect($clinic->contact_email)->toBe('hello@example.com')
        ->and(OrganizationSetting::withoutGlobalScopes()->where('key', 'clinic_'.$clinic->id)->where('group', 'clinic_profile')->first()->value['city'])->toBe('Pune');

    ($this->asOwner)()->put(route('admin.profile.update'), ['name' => '', 'website' => 'javascript:alert(1)', 'pincode' => '12', 'logo' => UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml')])
        ->assertSessionHasErrors(['name', 'website', 'pincode', 'logo']);

    ($this->asOwner)()->get(route('admin.profile.show'))->assertInertia(fn (Assert $page) => $page
        ->component('ClinicPortal/Settings/Profile', true)->where('profile.city', 'Pune')->where('canEdit', true));
});

test('a member limited to one branch cannot change the clinic profile', function () {
    ($this->asManager)()->put(route('admin.profile.update'), ['name' => 'Taken over'])->assertForbidden();
});

test('a branch manager sees and edits only their own branch', function () {
    ($this->asManager)()->get(route('admin.branches.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('branches', 1)->where('branches.0.id', $this->f->branch->id)->where('canManageAll', false));

    ($this->asManager)()->get(route('admin.branches.show', $this->f->branch))->assertOk();
    ($this->asManager)()->get(route('admin.branches.show', $this->east))->assertForbidden();
    ($this->asManager)()->put(route('admin.branches.update', $this->east), ($this->payload)($this->east, ['name' => 'Hijacked']))->assertForbidden();
    ($this->asManager)()->put(route('admin.branches.update', $this->f->branch), ($this->payload)($this->f->branch, ['city' => 'Pune']))->assertSessionHasNoErrors();

    ($this->asManager)()->post(route('admin.branches.store'), ['name' => 'New', 'slug' => 'new', 'status' => 'active'])->assertForbidden();
    ($this->asManager)()->delete(route('admin.branches.destroy', $this->east))->assertForbidden();
    ($this->asManager)()->put(route('admin.layout.update'), ['floors_enabled' => false, 'rooms_enabled' => false])->assertForbidden();
    ($this->asManager)()->post(route('admin.branches.floors.store', $this->east), ['name' => 'Attic'])->assertForbidden();
    ($this->asManager)()->put(route('admin.branches.special-hours', $this->east), ['days' => []])->assertForbidden();
    ($this->asManager)()->post(route('admin.rooms.store'), ['branch_id' => $this->east->id, 'name' => 'X', 'key' => 'x', 'type' => 'chair'])->assertSessionHasErrors('branch_id');
    ($this->asManager)()->put(route('admin.rooms.update', ($this->room)($this->east)), ['branch_id' => $this->f->branch->id, 'name' => 'X', 'key' => 'x', 'type' => 'chair'])->assertForbidden();

    expect($this->east->fresh()->name)->toBe('East');
});

test('branches of another clinic are never reachable', function () {
    $other = ReceptionFixture::make('other-clinic');

    ($this->asOwner)()->get(route('admin.branches.show', $other->branch))->assertForbidden();
    ($this->asOwner)()->post(route('admin.branches.floors.store', $other->branch), ['name' => 'Roof'])->assertForbidden();
});

test('the main branch cannot be dropped or deactivated, and switching main leaves exactly one', function () {
    ($this->asOwner)()->put(route('admin.branches.update', $this->f->branch), ($this->payload)($this->f->branch, ['is_main' => false]))->assertSessionHasErrors('is_main');
    ($this->asOwner)()->put(route('admin.branches.update', $this->f->branch), ($this->payload)($this->f->branch, ['status' => 'inactive']))->assertSessionHasErrors('status');

    ($this->asOwner)()->put(route('admin.branches.update', $this->east), ($this->payload)($this->east, ['is_main' => true]))->assertSessionHasNoErrors();
    expect(Branch::withoutGlobalScopes()->where('clinic_id', $this->f->clinic->id)->where('is_main', true)->pluck('id')->all())->toBe([$this->east->id]);
});

test('a branch keeps its manager and email, refuses a repeated code and hours that end before they start', function () {
    ($this->asOwner)()->put(route('admin.branches.update', $this->east), ($this->payload)($this->east, ['manager_employee_id' => $this->f->doctorA->id, 'email' => 'east@example.com']))
        ->assertSessionHasNoErrors();
    ($this->asOwner)()->get(route('admin.branches.show', $this->east))->assertInertia(fn (Assert $page) => $page
        ->component('ClinicPortal/Admin/BranchShow', true)->where('branch.manager_name', 'Dr. Asha Mehta')->where('branch.email', 'east@example.com'));

    ($this->asOwner)()->put(route('admin.branches.update', $this->east), ($this->payload)($this->east, ['slug' => $this->f->branch->slug]))->assertSessionHasErrors('slug');
    ($this->asOwner)()->put(route('admin.branches.update', $this->east), ($this->payload)($this->east, ['operating_hours' => [
        ['day_of_week' => 1, 'open_time' => '18:00', 'close_time' => '09:00', 'is_closed' => false],
    ]]))->assertSessionHasErrors('operating_hours.0.close_time');
    expect(ClinicOperatingHour::withoutGlobalScopes()->where('branch_id', $this->east->id)->exists())->toBeFalse();

    $outsider = ReceptionFixture::make('manager-outsider');
    ($this->asOwner)()->put(route('admin.branches.update', $this->east), ($this->payload)($this->east, ['manager_employee_id' => $outsider->doctorA->id]))
        ->assertSessionHasErrors('manager_employee_id');
});

test('the branch list is searched and filtered on the server', function () {
    ($this->asOwner)()->get(route('admin.branches.index', ['search' => 'eas']))->assertInertia(fn (Assert $page) => $page
        ->component('ClinicPortal/Admin/Branches', true)->has('branches', 1)->where('branches.0.name', 'East')->where('totals.active', 2));
    ($this->asOwner)()->get(route('admin.branches.index', ['status' => 'inactive']))->assertInertia(fn (Assert $page) => $page->has('branches', 0));
});

test('renaming a floor moves its rooms and doctors, and an occupied floor cannot be archived', function () {
    ($this->asOwner)()->post(route('admin.branches.floors.store', $this->f->branch), ['name' => 'First'])->assertSessionHasNoErrors();
    ($this->asOwner)()->post(route('admin.branches.floors.store', $this->f->branch), ['name' => 'first'])->assertSessionHasErrors('floor');
    $room = ($this->room)($this->f->branch, ['floor' => 'First']);
    DB::table('clinic_employee_floors')->insert(['clinic_employee_id' => $this->f->doctorA->id, 'branch_id' => $this->f->branch->id, 'floor' => 'First']);

    ($this->asOwner)()->put(route('admin.branches.floors.status', $this->f->branch), ['name' => 'First', 'active' => false])->assertSessionHasErrors('floor');
    ($this->asOwner)()->put(route('admin.branches.floors.rename', $this->f->branch), ['from' => 'First', 'to' => 'Level 1'])->assertSessionHasNoErrors();
    expect($room->fresh()->floor)->toBe('Level 1')
        ->and(DB::table('clinic_employee_floors')->value('floor'))->toBe('Level 1');

    $room->update(['is_active' => false]);
    DB::table('clinic_employee_floors')->delete();
    ($this->asOwner)()->put(route('admin.branches.floors.status', $this->f->branch), ['name' => 'Level 1', 'active' => false])->assertSessionHasNoErrors();

    expect(app(BranchLayout::class)->isArchivedFloor($this->f->branch->id, 'Level 1'))->toBeTrue();
    ($this->asOwner)()->post(route('admin.rooms.store'), ['branch_id' => $this->f->branch->id, 'name' => 'New', 'key' => 'new', 'type' => 'chair', 'floor' => 'Level 1'])
        ->assertSessionHasErrors('floor');
});

test('each floor and room configuration routes a doctor as expected', function (bool $floors, bool $rooms, array $expected) {
    $room = ($this->room)($this->f->branch, ['floor' => '2']);
    $this->f->doctorA->rooms()->attach($room->id);
    DB::table('clinic_employee_floors')->insert(['clinic_employee_id' => $this->f->doctorB->id, 'branch_id' => $this->f->branch->id, 'floor' => '3']);

    ($this->asOwner)()->put(route('admin.layout.update'), ['floors_enabled' => $floors, 'rooms_enabled' => $rooms])->assertSessionHasNoErrors();

    $placed = app(QueueRoutingService::class)->placements($this->f->clinic->fresh(), $this->f->branch, [$this->f->doctorA->id, $this->f->doctorB->id]);
    expect([$placed[$this->f->doctorA->id]['room'], $placed[$this->f->doctorA->id]['floor'], $placed[$this->f->doctorB->id]['floor']])->toBe($expected)
        // Switching a part off hides it; nothing is deleted.
        ->and($room->fresh()->floor)->toBe('2')
        ->and(DB::table('clinic_employee_floors')->count())->toBe(1);
})->with([
    'floors and rooms' => [true, true, ['Chair 1', '2', '3']],
    'floors only' => [true, false, [null, null, '3']],
    'neither' => [false, false, [null, null, null]],
]);

test('a room with appointments is neither deleted nor moved to another branch', function () {
    $room = ($this->room)($this->f->branch);
    $this->f->appointment($this->f->patient(), $this->f->doctorA, CarbonImmutable::parse('2026-09-30 11:00'))->update(['room_id' => $room->id]);

    ($this->asOwner)()->delete(route('admin.rooms.destroy', $room))->assertSessionHas('error');
    ($this->asOwner)()->put(route('admin.rooms.update', $room), ['branch_id' => $this->east->id, 'name' => $room->name, 'key' => $room->key, 'type' => 'chair'])
        ->assertSessionHasErrors('branch_id');
    expect($room->fresh()->branch_id)->toBe($this->f->branch->id);
});

test('a date with special hours replaces the weekly hours for booking and the calendar', function () {
    ClinicOperatingHour::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'day_of_week' => 3, 'open_time' => '09:00', 'close_time' => '18:00', 'is_closed' => false]);
    ($this->asOwner)()->put(route('admin.branches.special-hours', $this->f->branch), ['days' => [
        ['date' => '2026-09-30', 'is_closed' => false, 'open_time' => '10:00', 'close_time' => '13:00'],
    ]])->assertSessionHasNoErrors();

    // With two branches a doctor must be placed to appear at one.
    $this->f->doctorA->branches()->sync([$this->f->branch->id]);
    $book = fn (string $at) => ($this->asOwner)()->post('/clinic/appointments', [
        'patient_id' => $this->f->patient()->id, 'practitioner_id' => $this->f->doctorA->id, 'scheduled_at' => $at, 'duration_minutes' => 30,
    ]);
    $book('2026-09-30 15:00:00')->assertSessionHasErrors('scheduled_at');
    $book('2026-09-30 11:00:00')->assertSessionHasNoErrors();

    $day = app(AppointmentAvailabilityService::class)->branchDays($this->f->clinic, $this->f->branch, CarbonImmutable::parse('2026-09-30'), CarbonImmutable::parse('2026-09-30'))['2026-09-30'];
    expect($day)->toMatchArray(['open' => true, 'start' => '10:00', 'end' => '13:00']);

    ($this->asOwner)()->put(route('admin.branches.special-hours', $this->f->branch), ['days' => [
        ['date' => '2026-09-30', 'is_closed' => false, 'open_time' => '13:00', 'close_time' => '10:00'],
    ]])->assertSessionHasErrors('days.0.close_time');
});

test('a holiday range is added day by day, can be edited, and never doubles a day', function () {
    ($this->asOwner)()->post(route('admin.holidays.store'), ['name' => 'Diwali', 'holiday_date' => '2026-11-08', 'end_date' => '2026-11-10'])->assertSessionHasNoErrors();
    expect(ClinicHoliday::query()->withoutGlobalScopes()->count())->toBe(3);

    ($this->asOwner)()->post(route('admin.holidays.store'), ['name' => 'Again', 'holiday_date' => '2026-11-09'])->assertSessionHasErrors('holiday_date');
    ($this->asOwner)()->post(route('admin.holidays.store'), ['name' => 'Long', 'holiday_date' => '2027-01-01', 'end_date' => '2027-03-01'])->assertSessionHasErrors('end_date');

    $first = ClinicHoliday::query()->withoutGlobalScopes()->orderBy('holiday_date')->first();
    ($this->asOwner)()->put(route('admin.holidays.update', $first->id), ['name' => 'Dhanteras', 'holiday_date' => '2026-11-06'])->assertSessionHasNoErrors();
    expect($first->fresh()->name)->toBe('Dhanteras')->and($first->fresh()->holiday_date->toDateString())->toBe('2026-11-06');
    ($this->asOwner)()->put(route('admin.holidays.update', $first->id), ['name' => 'Clash', 'holiday_date' => '2026-11-09'])->assertSessionHasErrors('holiday_date');
});

test('a member limited to one branch changes only that branch\'s holidays', function () {
    $all = ClinicHoliday::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => null, 'name' => 'All', 'holiday_date' => '2026-10-20']);

    ($this->asManager)()->post(route('admin.holidays.store'), ['name' => 'Mine', 'holiday_date' => '2026-10-21', 'branch_id' => $this->f->branch->id])->assertSessionHasNoErrors();
    ($this->asManager)()->post(route('admin.holidays.store'), ['name' => 'Everyone', 'holiday_date' => '2026-10-22'])->assertForbidden();
    ($this->asManager)()->post(route('admin.holidays.store'), ['name' => 'Theirs', 'holiday_date' => '2026-10-22', 'branch_id' => $this->east->id])->assertForbidden();
    ($this->asManager)()->delete(route('admin.holidays.destroy', $all->id))->assertForbidden();
});

test('reception has no access to clinic layout or profile', function () {
    [$desk, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);

    foreach (['admin.branches.index', 'admin.rooms.index', 'admin.profile.show', 'admin.holidays.index'] as $route) {
        $this->actingAs($desk)->withSession($session)->get(route($route))->assertForbidden();
    }
});

test('one holiday can cover several chosen branches, and a manager cannot reach past their own', function () {
    $both = ['name' => 'Camp', 'holiday_date' => '2026-10-21', 'branch_ids' => [$this->f->branch->id, $this->east->id]];

    ($this->asManager)()->post(route('admin.holidays.store'), $both)->assertForbidden();
    expect(ClinicHoliday::query()->withoutGlobalScopes()->count())->toBe(0);

    ($this->asOwner)()->post(route('admin.holidays.store'), $both)->assertSessionHasNoErrors();
    expect(ClinicHoliday::query()->withoutGlobalScopes()->orderBy('branch_id')->pluck('branch_id')->all())->toBe([$this->f->branch->id, $this->east->id]);
});

test('closed days typed into the calendar settings become holidays once', function () {
    $clinic = $this->f->clinic;
    $settings = app(AppointmentSettingsService::class);
    $settings->update($clinic, [...$settings->resolve($clinic), 'holidays' => ['2026-10-02']], $this->f->owner);

    ($this->asManager)()->post(route('admin.holidays.calendar'))->assertForbidden();
    ($this->asOwner)()->post(route('admin.holidays.calendar'))->assertSessionHasNoErrors();

    expect(ClinicHoliday::query()->withoutGlobalScopes()->whereNull('branch_id')->count())->toBe(1)
        ->and($settings->resolve($clinic->fresh())['holidays'])->toBe([]);
});

test('a branch keeps its own weekly hours and break, and booking follows them', function () {
    $days = [['day_of_week' => 3, 'is_closed' => false, 'open_time' => '09:00', 'close_time' => '17:00', 'break_start' => '12:00', 'break_end' => '13:00']];

    ($this->asManager)()->put(route('admin.branches.hours', $this->east), ['days' => $days])->assertForbidden();
    ($this->asOwner)()->put(route('admin.branches.hours', $this->f->branch), ['days' => [[...$days[0], 'break_end' => '18:00']]])->assertSessionHasErrors('days.0.break_end');
    ($this->asManager)()->put(route('admin.branches.hours', $this->f->branch), ['days' => $days])->assertSessionHasNoErrors();

    expect(app(BranchLayout::class)->breaks($this->f->branch->id))->toBe([3 => ['12:00', '13:00']])
        ->and(ClinicOperatingHour::query()->withoutGlobalScopes()->where('branch_id', $this->f->branch->id)->where('day_of_week', 3)->value('open_time'))->toStartWith('09:00');

    $lunch = CarbonImmutable::parse('2026-09-30 12:30', 'Asia/Kolkata');
    expect(app(AppointmentConflictService::class)->checkConflict($this->f->branch, $this->f->doctorA->id, $lunch, 15))->toContain('break');
});

test('a branch can answer the queue questions its own way, and go back to the clinic\'s', function () {
    $flow = app(PatientFlowConfigService::class);

    ($this->asManager)()->put(route('admin.branches.queue', $this->east), ['own' => false])->assertForbidden();
    ($this->asOwner)()->put(route('admin.branches.queue', $this->east), ['own' => true, 'priority' => false, 'queue' => false, 'show_fee' => false])->assertSessionHasNoErrors();

    $clinic = $this->f->clinic->fresh();
    expect($flow->checkIn($clinic, $this->east)['priority'])->toBeFalse()
        ->and($flow->checkIn($clinic, $this->f->branch)['priority'])->toBeTrue()
        ->and($flow->priorities($clinic, $this->east))->toBe([VisitPriority::Normal]);

    ($this->asOwner)()->put(route('admin.branches.queue', $this->east), ['own' => false])->assertSessionHasNoErrors();
    expect($flow->checkIn($clinic, $this->east)['priority'])->toBeTrue();
});

test('a chair is kept as it is while rooms cannot hold chairs, and sits inside one once they can', function () {
    $room = ($this->room)($this->f->branch, ['name' => 'Operatory', 'type' => 'procedure', 'floor' => null]);
    $payload = ['branch_id' => $this->f->branch->id, 'name' => 'Chair A', 'key' => 'chair-a', 'type' => 'chair', 'is_active' => true, 'parent_id' => $room->id];

    ($this->asOwner)()->post(route('admin.rooms.store'), $payload)->assertSessionHasNoErrors();
    expect(ClinicRoom::query()->where('key', 'chair-a')->first()->parent_id)->toBe($room->id);

    ($this->asOwner)()->post(route('admin.rooms.store'), [...$payload, 'key' => 'chair-b', 'parent_id' => ($this->room)($this->east, ['type' => 'procedure'])->id])
        ->assertSessionHasErrors('parent_id');
});

test('a floor is deleted only when nothing is left on it', function () {
    $floors = route('admin.branches.floors.store', $this->f->branch);
    ($this->asOwner)()->post($floors, ['name' => 'First'])->assertSessionHasNoErrors();
    $room = ($this->room)($this->f->branch, ['floor' => 'First', 'is_active' => false]);

    ($this->asOwner)()->delete($floors, ['name' => 'First'])->assertSessionHasErrors('floor');

    $room->delete();
    ($this->asOwner)()->delete($floors, ['name' => 'First'])->assertSessionHasNoErrors();
    expect(app(BranchLayout::class)->floors([$this->f->branch->id])[$this->f->branch->id])->toBe([]);

    ($this->asManager)()->delete(route('admin.branches.floors.store', $this->east), ['name' => 'First'])->assertForbidden();
});

test('a branch that is someone\'s only branch, or has money on record, is not deleted', function () {
    $employeeId = $this->f->doctor('Dr Only East')->id;
    DB::table('clinic_employee_branches')->where('clinic_employee_id', $employeeId)->delete();
    DB::table('clinic_employee_branches')->insert(['clinic_employee_id' => $employeeId, 'branch_id' => $this->east->id, 'clinic_id' => $this->f->clinic->id]);

    ($this->asOwner)()->delete(route('admin.branches.destroy', $this->east))->assertSessionHas('error');
    expect($this->east->fresh())->not->toBeNull();

    DB::table('clinic_employee_branches')->insert(['clinic_employee_id' => $employeeId, 'branch_id' => $this->f->branch->id, 'clinic_id' => $this->f->clinic->id]);
    $category = DB::table('clinic_expense_categories')->insertGetId(['clinic_id' => $this->f->clinic->id, 'name' => 'Rent', 'created_at' => now(), 'updated_at' => now()]);
    $expense = DB::table('clinic_expenses')->insertGetId([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->east->id, 'spent_on' => '2026-09-28', 'category_id' => $category, 'title' => 'Rent', 'amount' => 500, 'created_at' => now(), 'updated_at' => now(),
    ]);

    ($this->asOwner)()->delete(route('admin.branches.destroy', $this->east))->assertSessionHas('error', 'East has expenses on record and cannot be deleted. Set it to inactive instead.');

    DB::table('clinic_expenses')->where('id', $expense)->delete();
    ($this->asOwner)()->delete(route('admin.branches.destroy', $this->east))->assertSessionHas('success');
    expect($this->east->fresh())->toBeNull();
});

test('the clinic profile is the one place for names and logos, and a partial save keeps the rest', function () {
    $this->f->clinic->update(['display_name' => 'Old Shown Name', 'use_clinic_logo_for_invoice' => true]);

    ($this->asOwner)()->put(route('admin.profile.update'), ['name' => 'Smile Studio'])->assertSessionHasNoErrors();
    expect($this->f->clinic->fresh()->display_name)->toBe('Old Shown Name');

    ($this->asOwner)()->put(route('admin.profile.update'), [
        'name' => 'Smile Studio', 'display_name' => 'Smile', 'use_clinic_logo_for_invoice' => 0,
        'invoice_logo' => UploadedFile::fake()->create('bill.png', 20, 'image/png'),
    ])->assertSessionHasNoErrors();

    $clinic = $this->f->clinic->fresh();
    Storage::disk('public')->assertExists($clinic->invoice_logo_path);
    expect($clinic->display_name)->toBe('Smile')->and($clinic->use_clinic_logo_for_invoice)->toBeFalse();

    ($this->asManager)()->put(route('admin.settings.update'), ['display_name' => 'Hijacked'])->assertForbidden();
});
