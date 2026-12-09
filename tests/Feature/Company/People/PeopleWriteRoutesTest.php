<?php

use App\Models\CompanyChecklistItem;
use App\Models\CompanyEmployee;
use App\Models\CompanyEmployeeDocument;
use App\Models\CompanyGoal;
use App\Models\CompanyLeaveType;
use App\Models\CompanyOfficeHours;
use App\Models\CompensationComponent;
use App\Models\EmployeeCompensation;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

/**
 * The People write routes with no test of their own: onboarding checklist steps, compensation,
 * employee documents, leave types, office hours and goal removal. Each is tried by someone who holds
 * its permission and by someone who may only read People.
 */
function peopleActor(array $permissions): User
{
    setPermissionsTeamId(0);

    foreach ($permissions as $name) {
        Permission::findOrCreate($name, 'web');
    }

    $user = User::factory()->create(['user_type' => UserType::CompanyUser]);
    $user->givePermissionTo($permissions);

    return $user->fresh();
}

beforeEach(function () {
    $this->employee = CompanyEmployee::factory()->create();
    $this->hr = peopleActor(['view-employees', 'manage-employees', 'manage-payroll', 'view-payroll', 'manage-leave', 'view-leave', 'manage-attendance', 'view-attendance']);
    $this->reader = peopleActor(['view-employees', 'view-payroll', 'view-leave', 'view-attendance']);
});

it('adds an onboarding step for the right kind, and refuses a reader or an unknown kind', function () {
    $url = route('company.people.employees.checklist.store', $this->employee);

    $this->actingAs($this->reader)->post($url, ['kind' => 'joining', 'title' => 'Collect PAN'])->assertForbidden();
    $this->actingAs($this->hr)->post($url, ['kind' => 'sabbatical', 'title' => 'x'])->assertSessionHasErrors('kind');
    $this->actingAs($this->hr)->post($url, ['kind' => 'joining', 'title' => ''])->assertSessionHasErrors('title');

    $before = CompanyChecklistItem::where('employee_id', $this->employee->id)->count();
    $this->actingAs($this->hr)->post($url, ['kind' => 'joining', 'title' => 'Collect PAN'])->assertSessionHasNoErrors();

    expect(CompanyChecklistItem::where('employee_id', $this->employee->id)->where('title', 'Collect PAN')->count())->toBe(1)
        ->and(CompanyChecklistItem::where('employee_id', $this->employee->id)->count())->toBe($before + 1);
});

it('records compensation, closes the previous arrangement instead of overwriting it, and keeps a reader out', function () {
    $url = route('company.people.employees.compensation.store', $this->employee);
    $component = CompensationComponent::create(['code' => 'HRA', 'name' => 'HRA', 'type' => 'earning', 'calculation_type' => 'fixed', 'is_active' => true, 'sort_order' => 1]);

    $this->actingAs($this->reader)->post($url, ['base_salary' => 40000, 'effective_from' => '2026-01-01'])->assertForbidden();
    $this->actingAs($this->hr)->post($url, ['base_salary' => -5, 'effective_from' => '2026-01-01'])->assertSessionHasErrors('base_salary');
    $this->actingAs($this->hr)->post($url, ['base_salary' => 40000, 'effective_from' => '2026-01-01', 'lines' => [['component_id' => 99999, 'value' => 1]]])->assertSessionHasErrors('lines.0.component_id');
    expect(EmployeeCompensation::where('employee_id', $this->employee->id)->count())->toBe(0);

    $this->actingAs($this->hr)->post($url, ['base_salary' => 40000, 'effective_from' => '2026-01-01'])->assertSessionHasNoErrors();
    $this->actingAs($this->hr)->post($url, ['base_salary' => 50000, 'effective_from' => '2026-07-01', 'lines' => [['component_id' => $component->id, 'value' => 5000]]])->assertSessionHasNoErrors();

    $rows = EmployeeCompensation::where('employee_id', $this->employee->id)->orderBy('effective_from')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->effective_to->toDateString())->toBe('2026-06-30')
        ->and((float) $rows[0]->base_salary)->toBe(40000.0)
        ->and($rows[1]->effective_to)->toBeNull()
        ->and($rows[1]->lines()->count())->toBe(1);
});

it('stores an employee document privately, refuses a wrong file type, and keeps a reader out', function () {
    Storage::fake('private');
    $url = route('company.people.employees.documents.store', $this->employee);
    $body = fn (UploadedFile $file) => ['title' => 'Offer letter', 'category' => 'offer_letter', 'file' => $file];

    $this->actingAs($this->reader)->post($url, $body(UploadedFile::fake()->create('offer.pdf', 50, 'application/pdf')))->assertForbidden();
    $this->actingAs($this->hr)->post($url, $body(UploadedFile::fake()->create('virus.exe', 50, 'application/octet-stream')))->assertSessionHasErrors('file');
    $this->actingAs($this->hr)->post($url, ['category' => 'nonsense'] + $body(UploadedFile::fake()->create('offer.pdf', 50, 'application/pdf')))->assertSessionHasErrors('category');
    expect(CompanyEmployeeDocument::count())->toBe(0);

    $this->actingAs($this->hr)->post($url, $body(UploadedFile::fake()->create('offer.pdf', 50, 'application/pdf')))->assertSessionHasNoErrors();

    $document = CompanyEmployeeDocument::sole();
    expect($document->employee_id)->toBe($this->employee->id);
    Storage::disk('private')->assertExists($document->file_path);
});

it('updates a leave type, keeps its code unique, and refuses a reader', function () {
    $type = CompanyLeaveType::create(['code' => 'ANN', 'name' => 'Annual leave', 'is_paid' => true, 'requires_approval' => true, 'allows_half_day' => true, 'is_active' => true]);
    CompanyLeaveType::create(['code' => 'SICK', 'name' => 'Sick leave', 'is_paid' => true, 'requires_approval' => true, 'allows_half_day' => true, 'is_active' => true]);
    $url = route('company.people.leave-types.update', $type);

    $this->actingAs($this->reader)->put($url, ['code' => 'ANN', 'name' => 'Hijacked'])->assertForbidden();
    $this->actingAs($this->hr)->put($url, ['code' => 'SICK', 'name' => 'Annual leave'])->assertSessionHasErrors('code');
    $this->actingAs($this->hr)->put($url, ['code' => 'ANN', 'name' => 'Annual leave', 'days_per_year' => 400])->assertSessionHasErrors('days_per_year');

    $this->actingAs($this->hr)->put($url, ['code' => 'ANN', 'name' => 'Paid annual leave', 'days_per_year' => 18, 'colour' => '#336699'])->assertSessionHasNoErrors();

    expect($type->fresh()->name)->toBe('Paid annual leave')->and((float) $type->fresh()->days_per_year)->toBe(18.0);
});

it('saves office hours, rejects an end before the start, and refuses a reader', function () {
    $url = route('company.people.working-calendar.office-hours.update');
    $hours = ['starts_at' => '10:00', 'ends_at' => '19:00', 'grace_minutes' => 10, 'remind_missing' => false];

    $this->actingAs($this->reader)->put($url, $hours)->assertForbidden();
    $this->actingAs($this->hr)->put($url, ['ends_at' => '09:00'] + $hours)->assertSessionHasErrors('ends_at');
    $this->actingAs($this->hr)->put($url, ['grace_minutes' => 500] + $hours)->assertSessionHasErrors('grace_minutes');

    $this->actingAs($this->hr)->put($url, $hours)->assertSessionHasNoErrors();

    $saved = CompanyOfficeHours::current();
    expect($saved->grace_minutes)->toBe(10)->and($saved->remind_missing)->toBeFalse();
});

it('removes a goal for someone who manages employees only', function () {
    $goal = CompanyGoal::create(['employee_id' => $this->employee->id, 'title' => 'Close 10 deals', 'metric' => 'deals', 'target' => 10, 'progress' => 3, 'created_by' => $this->hr->id]);

    $this->actingAs($this->reader)->delete(route('company.performance.goals.destroy', $goal))->assertForbidden();
    expect(CompanyGoal::count())->toBe(1);

    $this->actingAs($this->hr)->delete(route('company.performance.goals.destroy', $goal))->assertSessionHas('success');
    expect(CompanyGoal::count())->toBe(0);
});
