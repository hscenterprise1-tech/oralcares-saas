<?php

declare(strict_types=1);

use App\ExpenseStatus;
use App\Http\Controllers\Company\People\AnnouncementController;
use App\Jobs\SendHrRemindersJob;
use App\LeaveRequestStatus;
use App\Models\CompanyAnnouncement;
use App\Models\CompanyAsset;
use App\Models\CompanyCandidate;
use App\Models\CompanyChecklistItem;
use App\Models\CompanyDepartment;
use App\Models\CompanyEmployee;
use App\Models\CompanyEmployeeDocument;
use App\Models\CompanyExpense;
use App\Models\CompanyGoal;
use App\Models\CompanyJobOpening;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanyLeaveType;
use App\Models\CompanyWorkItem;
use App\Models\Organization;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\Shared\Notification\Models\EnterpriseNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');
    Storage::fake('quarantine');
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->provider = Organization::factory()->provider()->create();

    $this->person = function (?string $role = null): CompanyEmployee {
        $user = User::factory()->companyUser()->create(['organization_id' => $this->provider->id]);
        $employee = CompanyEmployee::factory()->create(['user_id' => $user->id]);

        if ($role !== null) {
            app(CompanyRoleService::class)->assign($user, Role::findByName($role, 'web'));
        }

        return $employee;
    };
});

it('gives an employee with no role their own page', function () {
    $employee = ($this->person)();

    $this->actingAs($employee->user)->get(route('company.me.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Company/People/MySpace')->where('hasRecord', true));
});

it('takes an expense claim with a receipt, which only the claimant and finance can read', function () {
    $claimant = ($this->person)();
    $other = ($this->person)();
    $finance = ($this->person)('Finance Manager');

    $this->actingAs($claimant->user)->post(route('company.me.claims.store'), [
        'description' => 'Cab to the clinic',
        'category' => 'travel',
        'amount' => 450,
        'expense_date' => now()->toDateString(),
        'receipt' => UploadedFile::fake()->create('bill.pdf', 20, 'application/pdf'),
    ])->assertSessionHasNoErrors();

    $claim = CompanyExpense::sole();

    expect($claim->status)->toBe(ExpenseStatus::Submitted)
        ->and($claim->submitted_by)->toBe($claimant->user_id)
        ->and($claim->receipt_path)->not->toBeNull();

    $this->actingAs($claimant->user)->get(route('company.expense-receipts.show', $claim))->assertOk();
    $this->actingAs($finance->user->fresh())->get(route('company.expense-receipts.show', $claim))->assertOk();
    $this->actingAs($other->user)->get(route('company.expense-receipts.show', $claim))->assertForbidden();
});

it('accepts a claim dated today in the claimant’s own timezone', function () {
    $employee = ($this->person)();
    $employee->update(['timezone' => 'Asia/Kolkata']);
    $this->travelTo(now()->setTime(20, 0));

    $this->actingAs($employee->user)->post(route('company.me.claims.store'), [
        'description' => 'Late cab',
        'category' => 'travel',
        'amount' => 200,
        'expense_date' => now('Asia/Kolkata')->toDateString(),
    ])->assertSessionHasNoErrors();
});

it('keeps a staff document to its owner and HR', function () {
    $owner = ($this->person)();
    $other = ($this->person)();

    $this->actingAs($owner->user)->post(route('company.me.documents.store'), [
        'title' => 'PAN card',
        'category' => 'identity',
        'file' => UploadedFile::fake()->create('pan.pdf', 20, 'application/pdf'),
    ])->assertSessionHasNoErrors();

    $document = CompanyEmployeeDocument::sole();

    $this->actingAs($owner->user)->get(route('company.people.documents.download', $document))->assertOk();
    $this->actingAs($other->user)->get(route('company.people.documents.download', $document))->assertForbidden();
    $this->actingAs($owner->user)->delete(route('company.people.documents.destroy', $document))->assertForbidden();
});

it('hands an asset to one person at a time and keeps its history', function () {
    $hr = ($this->person)('HR Manager')->user->fresh();
    $first = ($this->person)();
    $second = ($this->person)();

    $this->actingAs($hr)->post(route('company.people.assets.store'), ['name' => 'ThinkPad', 'category' => 'laptop'])->assertSessionHasNoErrors();
    $asset = CompanyAsset::sole();

    $this->actingAs($hr)->post(route('company.people.assets.assign', $asset), ['employee_id' => $first->id])->assertSessionHasNoErrors();
    $this->actingAs($hr)->post(route('company.people.assets.assign', $asset), ['employee_id' => $second->id])->assertSessionHasErrors('employee_id');
    $this->actingAs($hr)->post(route('company.people.assets.status', $asset), ['status' => 'available'])->assertSessionHasNoErrors();

    expect($asset->fresh()->employee_id)->toBeNull()
        ->and($asset->events()->pluck('action')->all())->toBe(['returned', 'assigned', 'added']);
});

it('lets HR correct an asset without touching who holds it', function () {
    $hr = ($this->person)('HR Manager')->user->fresh();
    $holder = ($this->person)();
    $this->actingAs($hr)->post(route('company.people.assets.store'), ['name' => 'ThinkPad', 'category' => 'laptop']);
    $asset = CompanyAsset::sole();
    $this->actingAs($hr)->post(route('company.people.assets.assign', $asset), ['employee_id' => $holder->id]);

    $this->actingAs($hr)->put(route('company.people.assets.update', $asset), ['name' => 'ThinkPad T14', 'category' => 'laptop', 'serial_number' => 'SN-1'])->assertSessionHasNoErrors();

    expect($asset->fresh()->name)->toBe('ThinkPad T14')
        ->and($asset->fresh()->serial_number)->toBe('SN-1')
        ->and($asset->fresh()->employee_id)->toBe($holder->id);
});

it('lets only the giver or HR correct a task', function () {
    $giver = ($this->person)();
    $other = ($this->person)();
    $item = CompanyWorkItem::create(['title' => 'Old', 'assignee_id' => $other->id, 'priority' => 'normal', 'created_by' => $giver->user_id]);
    $changes = ['title' => 'New', 'assignee_id' => $giver->id, 'priority' => 'high'];

    $this->actingAs($other->user)->put(route('company.work.update', $item), $changes)->assertForbidden();
    $this->actingAs($giver->user)->put(route('company.work.update', $item), $changes)->assertSessionHasNoErrors();

    expect($item->fresh()->title)->toBe('New')
        ->and($item->fresh()->assignee_id)->toBe($giver->id);
});

it('lets HR correct a goal and a notice, and dates them by India’s calendar', function () {
    /* 20:00 UTC on the 3rd is already the 4th in India. */
    $this->travelTo(CarbonImmutable::parse('2026-12-03 20:00:00', 'UTC'));
    $hr = ($this->person)('HR Manager')->user->fresh();
    $staff = ($this->person)();
    $goal = CompanyGoal::create(['employee_id' => $staff->id, 'title' => 'Old goal', 'created_by' => $hr->id]);
    $notice = CompanyAnnouncement::create(['title' => 'Old', 'body' => 'Body', 'published_by' => $hr->id]);
    $changes = ['title' => 'Fixed', 'body' => 'Body', 'pinned' => false];

    $this->actingAs($staff->user)->put(route('company.performance.goals.update', $goal), ['title' => 'Mine'])->assertForbidden();
    $this->actingAs($staff->user)->put(route('company.people.announcements.update', $notice), $changes)->assertForbidden();
    $this->actingAs($hr)->put(route('company.performance.goals.update', $goal), ['title' => 'New goal'])->assertSessionHasNoErrors();
    $this->actingAs($hr)->put(route('company.people.announcements.update', $notice), $changes)->assertSessionHasNoErrors();

    expect($goal->fresh()->title)->toBe('New goal')
        ->and($goal->fresh()->employee_id)->toBe($staff->id)
        ->and($notice->fresh()->title)->toBe('Fixed')
        ->and(AnnouncementController::row($notice->fresh())['published'])->toBe('2026-12-04');
});

it('counts a goal from the work itself and refuses a typed percentage', function () {
    $this->travelTo('2026-12-10 06:00:00');
    $hr = ($this->person)('HR Manager')->user->fresh();
    $staff = ($this->person)();

    foreach (['2026-12-02 10:00:00', '2026-11-20 10:00:00', null] as $done) {
        CompanyWorkItem::create(['title' => 'Task', 'assignee_id' => $staff->id, 'priority' => 'normal', 'created_by' => $hr->id])
            ->forceFill(['done_at' => $done])->save();
    }

    $this->actingAs($hr)->post(route('company.performance.goals.store'), [
        'employee_id' => $staff->id, 'title' => 'Finish four', 'metric' => 'tasks_done', 'target' => 4, 'starts_on' => '2026-12-01',
    ])->assertSessionHasNoErrors();

    $this->actingAs($hr)->get(route('company.performance.index'))
        ->assertInertia(fn ($page) => $page->where('goals.0.achieved', 1)->where('goals.0.progress', 25));

    $this->actingAs($hr)->post(route('company.performance.goals.progress', CompanyGoal::sole()), ['progress' => 100])->assertStatus(422);
});

it('needs a target and a first day for a counted goal', function () {
    $hr = ($this->person)('HR Manager')->user->fresh();

    $this->actingAs($hr)->post(route('company.performance.goals.store'), [
        'employee_id' => ($this->person)()->id, 'title' => 'Win', 'metric' => 'deals_won',
    ])->assertSessionHasErrors(['target', 'starts_on']);
});

it('starts a checklist once and ticks its steps', function () {
    $hr = ($this->person)('HR Manager')->user->fresh();
    $joiner = ($this->person)();

    foreach (range(1, 2) as $ignored) {
        $this->actingAs($hr)->post(route('company.people.employees.checklist.start', $joiner), ['kind' => 'joining'])->assertSessionHasNoErrors();
    }

    expect(CompanyChecklistItem::count())->toBe(count(CompanyChecklistItem::TEMPLATES['joining']));

    $step = CompanyChecklistItem::first();
    $this->actingAs($hr)->post(route('company.people.checklist.toggle', $step));

    expect($step->fresh()->done_at)->not->toBeNull()
        ->and($step->fresh()->done_by)->toBe($hr->id);
});

it('shows a published announcement to everyone and hides an expired one', function () {
    $hr = ($this->person)('HR Manager')->user->fresh();
    $staff = ($this->person)()->user;
    CompanyAnnouncement::create(['title' => 'Old news', 'body' => 'Gone', 'expires_on' => now()->subDay()]);

    $this->actingAs($hr)->post(route('company.people.announcements.store'), ['title' => 'Holiday on Friday', 'body' => 'Office closed.'])
        ->assertSessionHasNoErrors();

    $this->actingAs($staff)->get(route('company.me.index'))
        ->assertInertia(fn ($page) => $page->has('announcements', 1)->where('announcements.0.title', 'Holiday on Friday'));
});

it('tracks a candidate and refuses new ones on a closed position', function () {
    $hr = ($this->person)('HR Manager')->user->fresh();

    $this->actingAs($hr)->post(route('company.people.hiring.openings.store'), ['title' => 'Support executive', 'positions' => 2])->assertSessionHasNoErrors();
    $opening = CompanyJobOpening::sole();

    $this->actingAs($hr)->post(route('company.people.hiring.candidates.store', $opening), ['name' => 'Asha'])->assertSessionHasNoErrors();
    $this->actingAs($hr)->put(route('company.people.hiring.candidates.update', CompanyCandidate::sole()), ['stage' => 'interview'])->assertSessionHasNoErrors();
    $this->actingAs($hr)->post(route('company.people.hiring.openings.status', $opening), ['status' => 'closed']);
    $this->actingAs($hr)->post(route('company.people.hiring.candidates.store', $opening), ['name' => 'Late'])->assertSessionHasErrors('name');

    expect(CompanyCandidate::sole()->stage)->toBe('interview');
});

it('carries a hired candidate into the new-employee form, and offers it only until they are on the books', function () {
    $hr = ($this->person)('HR Manager')->user->fresh();
    $department = CompanyDepartment::factory()->create();
    $opening = CompanyJobOpening::create(['title' => 'Support executive', 'positions' => 2, 'department_id' => $department->id, 'status' => 'open']);
    $hired = $opening->candidates()->create(['name' => 'Sneha Kulkarni', 'email' => 'sneha.k@example.com', 'phone' => '9820012345', 'stage' => 'hired']);
    $interviewing = $opening->candidates()->create(['name' => 'Rohan Das', 'stage' => 'interview']);

    $candidates = function () use ($hr) {
        $found = [];

        test()->actingAs($hr)->get(route('company.people.hiring.index'))
            ->assertInertia(function ($page) use (&$found) {
                $found = $page->toArray()['props']['openings'][0]['candidates'];
            });

        return collect($found)->keyBy('name');
    };

    expect($candidates()['Sneha Kulkarni']['employee_id'])->toBeNull();

    $this->actingAs($hr)->get(route('company.people.employees.create', ['candidate' => $hired->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('prefill', [
            'name' => 'Sneha Kulkarni',
            'email' => 'sneha.k@example.com',
            'phone' => '9820012345',
            'designation' => 'Support executive',
            'department_id' => $department->id,
            'notes' => null,
        ]));

    /* Not hired yet, or an id that means nothing: an ordinary blank form. */
    foreach ([$interviewing->id, 999999] as $candidate) {
        $this->actingAs($hr)->get(route('company.people.employees.create', ['candidate' => $candidate]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('prefill', null));
    }

    $joined = CompanyEmployee::factory()->create(['user_id' => User::factory()->companyUser()->create(['email' => 'sneha.k@example.com', 'organization_id' => $this->provider->id])->id]);

    expect($candidates()['Sneha Kulkarni']['employee_id'])->toBe($joined->id);
});

it('refuses HR actions to staff who do not manage employees', function () {
    $staff = ($this->person)()->user;
    $asset = CompanyAsset::create(['asset_code' => 'AST-1', 'name' => 'Phone', 'category' => 'phone', 'status' => 'available']);

    $this->actingAs($staff)->get(route('company.people.hiring.index'))->assertForbidden();
    $this->actingAs($staff)->get(route('company.people.assets.index'))->assertForbidden();
    $this->actingAs($staff)->post(route('company.people.assets.assign', $asset), ['employee_id' => 1])->assertForbidden();
    $this->actingAs($staff)->post(route('company.people.announcements.store'), ['title' => 'x', 'body' => 'y'])->assertForbidden();
});

it('tells the approver about a claim and the claimant about the decision', function () {
    $claimant = ($this->person)();
    $finance = ($this->person)('Finance Manager')->user->fresh();
    $notices = fn (User $user) => EnterpriseNotification::where('notifiable_id', $user->id)->get()->pluck('data.title')->all();

    $this->actingAs($claimant->user)->post(route('company.me.claims.store'), [
        'description' => 'Cab', 'category' => 'travel', 'amount' => 100, 'expense_date' => now()->toDateString(),
    ])->assertSessionHasNoErrors();

    expect($notices($finance))->toContain('Expense claim to approve');

    $this->actingAs($finance)->post(route('company.finance.expenses.transition', CompanyExpense::sole()), ['status' => 'approved'])
        ->assertSessionHasNoErrors();

    expect($notices($claimant->user))->toContain('Your expense claim is approved');
});

it('reminds HR of a paper thirty days before it expires, and not the day after', function () {
    $hr = ($this->person)('HR Manager')->user;
    $employee = ($this->person)();
    CompanyEmployeeDocument::create([
        'employee_id' => $employee->id, 'title' => 'Passport', 'category' => 'identity',
        'file_path' => 'x', 'file_name' => 'x.pdf', 'expires_on' => now('Asia/Kolkata')->addDays(30)->toDateString(),
    ]);

    app()->call([new SendHrRemindersJob, 'handle']);
    $this->travel(1)->days();
    app()->call([new SendHrRemindersJob, 'handle']);

    expect(EnterpriseNotification::where('notifiable_id', $hr->id)->count())->toBe(1);
});

it('lets an employee with no role apply for their own leave and tells their manager', function () {
    $manager = ($this->person)();
    $employee = ($this->person)();
    $employee->update(['manager_id' => $manager->id]);
    $type = CompanyLeaveType::create(['code' => 'CL', 'name' => 'Casual leave']);
    $day = now()->addWeek()->toDateString();

    $this->actingAs($employee->user)->post(route('company.me.leave.store'), [
        'leave_type_id' => $type->id,
        'start_date' => $day,
        'end_date' => $day,
        'half_day' => true,
    ])->assertSessionHasNoErrors();

    $leave = CompanyLeaveRequest::sole();
    expect($leave->employee_id)->toBe($employee->id)
        ->and((float) $leave->total_days)->toBe(0.5)
        ->and(EnterpriseNotification::where('title', 'Leave request to decide')->count())->toBe(1);

    $this->post(route('company.me.leave.store'), ['leave_type_id' => $type->id, 'start_date' => $day, 'end_date' => $day])
        ->assertSessionHasErrors('start_date');

    $this->post(route('company.people.leave.cancel', $leave))->assertSessionHasNoErrors();
    expect($leave->fresh()->status)->toBe(LeaveRequestStatus::Cancelled);
});

it('does not take leave from a login with no employee record', function () {
    $user = User::factory()->companyUser()->create(['organization_id' => $this->provider->id]);
    $type = CompanyLeaveType::create(['code' => 'CL', 'name' => 'Casual leave']);

    $this->actingAs($user)->post(route('company.me.leave.store'), [
        'leave_type_id' => $type->id,
        'start_date' => now()->toDateString(),
        'end_date' => now()->toDateString(),
    ])->assertForbidden();

    expect(CompanyLeaveRequest::count())->toBe(0);
});
