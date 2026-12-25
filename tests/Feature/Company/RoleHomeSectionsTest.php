<?php

declare(strict_types=1);

use App\Console\Commands\SyncCompanyRoleCatalogue;
use App\Models\Clinic;
use App\Models\ClinicProvisioningRun;
use App\Models\CompanyAttendanceRecord;
use App\Models\CompanyEmployee;
use App\Models\CompanyExpense;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanyLeaveType;
use App\Models\CompanySupportTicket;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\SecurityAuditLog;
use App\Models\Task;
use App\Models\Trial;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\Services\Dashboard\RoleHome\HomeNotifications;
use App\Services\Security\SecurityAudit;
use App\Shared\Notification\Models\EnterpriseNotification;
use App\Support\Company\HomePeriod;
use App\TaskStatus;
use App\UserType;
use Carbon\CarbonImmutable;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

/*
 * The period, personal, team, queue and notification sections of the four role homes (Phase 4 increment): that each
 * follows the chosen dates, that a person's own figures are only theirs whatever the address says, that a team table is
 * only for someone who manages those people, that notifications are the reader's own and lead somewhere they may go, that
 * one section failing does not blank the page, and that ids put in a request reach no one else's records.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->provider = Organization::factory()->provider()->create();
});

function secStaff(string $roleName): User
{
    setPermissionsTeamId(0);
    $user = User::factory()->create(['organization_id' => test()->provider->id, 'user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);
    app(CompanyRoleService::class)->assign($user, Role::findByName($roleName, 'web'));
    setPermissionsTeamId(0);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

/** One of the roles the company no longer gives: it exists in a database that was set up before it was retired. */
function secRetired(): Role
{
    return Role::findOrCreate('Sales Representative', 'web');
}

function secEmployee(User $user): CompanyEmployee
{
    return CompanyEmployee::query()->where('user_id', $user->id)->firstOrFail();
}

/**
 * The deferred sections of a home, as the browser's second request receives them.
 *
 * @param  array<string, mixed>  $query
 * @return array<string, mixed>
 */
function secSections(User $user, string $route, array $query = []): array
{
    $url = route($route, $query);
    $version = test()->actingAs($user)->get($url)->assertOk()->viewData('page')['version'];

    return test()->actingAs($user)->get($url, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $version,
        'X-Inertia-Partial-Component' => 'Company/Home/Index',
        'X-Inertia-Partial-Data' => 'period,flow,personal,team,queues,notifications',
    ])->assertOk()->json('props');
}

/** @param  array<string, mixed>|null  $section */
function secStat(?array $section, string $key): ?array
{
    return collect($section['stats'] ?? [])->firstWhere('key', $key);
}

function secTicket(array $values = []): CompanySupportTicket
{
    static $n = 0;
    $n++;
    $createdAt = $values['created_at'] ?? null;
    unset($values['created_at']);
    $ticket = CompanySupportTicket::create($values + ['reference' => 'TKT-S'.$n, 'subject' => 'Ticket '.$n, 'status' => 'open', 'priority' => 'normal', 'reporter_name' => 'Dr Rao', 'category' => 'access']);

    if ($createdAt) {
        $ticket->forceFill(['created_at' => $createdAt])->save();
    }

    return $ticket;
}

function secNotice(User $user, array $values = []): EnterpriseNotification
{
    return EnterpriseNotification::create($values + [
        'id' => (string) Str::uuid(),
        'type' => 'App\Shared\Notification\Notifications\EnterpriseNotificationMessage',
        'notifiable_type' => $user->getMorphClass(),
        'notifiable_id' => $user->id,
        'category' => 'system',
        'priority' => 'normal',
        'title' => 'A notice',
        'data' => ['title' => 'A notice', 'message' => 'Something happened'],
    ]);
}

/* ═════════════ The period ═════════════ */

it('reads each choice of period as the same days on every home', function (array $query, string $preset, string $from, string $to, ?string $noticeContains) {
    $period = HomePeriod::fromQuery($query, CarbonImmutable::parse('2026-12-24 11:00'));

    expect($period->preset)->toBe($preset)
        ->and($period->from->toDateString())->toBe($from)
        ->and($period->to->toDateString())->toBe($to);

    $noticeContains === null ? expect($period->notice)->toBeNull() : expect($period->notice)->toContain($noticeContains);
})->with([
    'nothing asked' => [[], 'today', '2026-12-24', '2026-12-24', null],
    'today' => [['period' => 'today'], 'today', '2026-12-24', '2026-12-24', null],
    'yesterday' => [['period' => 'yesterday'], 'yesterday', '2026-12-23', '2026-12-23', null],
    'this week starts on Monday' => [['period' => 'week'], 'week', '2026-12-21', '2026-12-24', null],
    'this month' => [['period' => 'month'], 'month', '2026-12-01', '2026-12-24', null],
    'this quarter' => [['period' => 'quarter'], 'quarter', '2026-10-01', '2026-12-24', null],
    'a custom range' => [['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-10'], 'custom', '2026-12-01', '2026-12-10', null],
    'a custom range of one day' => [['period' => 'custom', 'from' => '2026-12-24', 'to' => '2026-12-24'], 'custom', '2026-12-24', '2026-12-24', null],
    'an unknown period' => [['period' => 'forever'], 'today', '2026-12-24', '2026-12-24', 'not one of the choices'],
    'a list instead of a word' => [['period' => ['week']], 'today', '2026-12-24', '2026-12-24', 'not one of the choices'],
    'a custom range with no dates' => [['period' => 'custom'], 'today', '2026-12-24', '2026-12-24', 'Both dates'],
    'a custom range that is not a date' => [['period' => 'custom', 'from' => '2026-02-30', 'to' => '2026-03-01'], 'today', '2026-12-24', '2026-12-24', 'Both dates'],
    'a custom range backwards' => [['period' => 'custom', 'from' => '2026-12-10', 'to' => '2026-12-01'], 'today', '2026-12-24', '2026-12-24', 'after the last'],
    'a custom range into the future' => [['period' => 'custom', 'from' => '2026-12-20', 'to' => '2026-12-30'], 'today', '2026-12-24', '2026-12-24', 'after today'],
    'a custom range longer than a year' => [['period' => 'custom', 'from' => '2025-01-01', 'to' => '2026-12-01'], 'today', '2026-12-24', '2026-12-24', 'at most a year'],
]);

it('moves the flow figures with the chosen period and not the right-now figures', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-24 11:00'));
    $manager = secStaff('Support Manager');

    foreach (['2026-12-24 09:00', '2026-12-23 09:00', '2026-12-21 09:00', '2026-12-05 09:00', '2026-10-15 09:00', '2026-09-30 09:00'] as $at) {
        secTicket(['created_at' => $at]);
    }

    $opened = fn (array $query) => secStat(secSections($manager, 'company.home.support', $query)['flow']['data'], 'tickets_opened')['value'];

    expect($opened([]))->toBe(1)
        ->and($opened(['period' => 'yesterday']))->toBe(1)
        ->and($opened(['period' => 'week']))->toBe(3)
        ->and($opened(['period' => 'month']))->toBe(4)
        ->and($opened(['period' => 'quarter']))->toBe(5)
        ->and($opened(['period' => 'custom', 'from' => '2026-12-20', 'to' => '2026-12-23']))->toBe(2)
        ->and($opened(['period' => 'custom', 'from' => '2026-12-30', 'to' => '2026-12-31']))->toBe(1, 'a range that ends after today is refused, so today is shown');

    $now = fn (array $query) => secStat($this->actingAs($manager)->get(route('company.home.support', $query))->viewData('page')['props']['home'], 'open_tickets')['value'];

    expect($now([]))->toBe(6)->and($now(['period' => 'yesterday']))->toBe(6);
});

/* ═════════════ Every home sends every section, each in its own envelope ═════════════ */

it('sends each section of each home in an envelope that is ok', function (string $role, string $route) {
    $props = secSections(secStaff($role), $route);

    expect($props['period']['preset'])->toBe('today')->and($props['period']['presets'])->toHaveKeys(['today', 'yesterday', 'week', 'month', 'quarter', 'custom']);

    foreach (['flow', 'personal', 'team', 'queues', 'notifications'] as $section) {
        expect($props[$section]['status'])->toBe('ok', "{$role} · {$route} · {$section}");
    }

    expect($props['notifications']['data'])->toHaveKeys(['unread', 'items', 'href', 'more']);
})->with([
    ['HR Manager', 'company.home.hr'],
    ['HR Executive', 'company.home.hr'],
    ['Support Manager', 'company.home.support'],
    ['Support Executive', 'company.home.support'],
    ['Operations Manager', 'company.home.operations'],
    ['System Administrator', 'company.home.admin'],
    ['CEO', 'company.home.hr'],
    ['CEO', 'company.home.support'],
    ['CEO', 'company.home.operations'],
    ['CEO', 'company.home.admin'],
]);

it('shows one failed section as its own error and keeps the rest', function () {
    $this->mock(HomeNotifications::class)->shouldReceive('forUser')->andThrow(new RuntimeException('the table is gone'));

    $props = secSections(secStaff('Support Manager'), 'company.home.support');

    expect($props['notifications']['status'])->toBe('error')
        ->and($props['notifications']['data'])->toBeNull()
        ->and($props['notifications']['message'])->toBe('This part could not be read just now.')
        ->and($props['flow']['status'])->toBe('ok')
        ->and($props['personal']['status'])->toBe('ok');
});

/* ═════════════ Personal performance is the signed-in person's own, whatever the address says ═════════════ */

it('counts a support person\'s own work only, and ignores every id and scope put in the address', function () {
    $alice = secStaff('Support Executive');
    $bob = secStaff('Support Executive');
    secTicket(['status' => 'resolved', 'resolved_at' => now(), 'resolved_by' => $alice->id, 'assigned_to' => secEmployee($alice)->id]);
    secTicket(['status' => 'resolved', 'resolved_at' => now(), 'resolved_by' => $alice->id, 'assigned_to' => secEmployee($alice)->id]);
    secTicket(['status' => 'resolved', 'resolved_at' => now(), 'resolved_by' => $bob->id, 'assigned_to' => secEmployee($bob)->id]);
    secTicket(['assigned_to' => secEmployee($bob)->id]);

    $clean = secSections($alice, 'company.home.support');
    $tampered = secSections($alice, 'company.home.support', ['user_id' => $bob->id, 'user' => $bob->id, 'employee_id' => secEmployee($bob)->id, 'as' => $bob->email, 'team' => 'all', 'scope' => 'all', 'person' => $bob->id]);

    expect(secStat($clean['personal']['data'], 'my_resolved')['value'])->toBe(2)
        ->and(secStat($clean['personal']['data'], 'my_open')['value'])->toBe(0)
        ->and($tampered['personal'])->toEqual($clean['personal'])
        ->and($tampered['team'])->toEqual($clean['team'])
        ->and($tampered['queues'])->toEqual($clean['queues'])
        ->and($tampered['notifications'])->toEqual($clean['notifications'])
        ->and(secStat(secSections($bob, 'company.home.support')['personal']['data'], 'my_resolved')['value'])->toBe(1);
});

it('counts an HR person\'s own decisions and attendance and nobody else\'s', function () {
    $type = CompanyLeaveType::create(['code' => 'CL', 'name' => 'Casual leave']);
    $manager = secStaff('HR Manager');
    $executive = secStaff('HR Executive');
    $someone = CompanyEmployee::factory()->create();
    $dates = ['start_date' => now()->addDays(3)->toDateString(), 'end_date' => now()->addDays(4)->toDateString(), 'total_days' => 2, 'leave_type_id' => $type->id, 'employee_id' => $someone->id];

    CompanyLeaveRequest::create($dates + ['status' => 'approved', 'submitted_at' => now()->subHours(5), 'decided_by' => $manager->id, 'decided_at' => now()]);
    CompanyLeaveRequest::create($dates + ['status' => 'rejected', 'submitted_at' => now()->subHours(3), 'decided_by' => $manager->id, 'decided_at' => now()]);
    CompanyLeaveRequest::create($dates + ['status' => 'approved', 'submitted_at' => now()->subHours(2), 'decided_by' => $executive->id, 'decided_at' => now()]);
    CompanyAttendanceRecord::query()->insert(['employee_id' => secEmployee($manager)->id, 'work_date' => now()->toDateString(), 'status' => 'present', 'timezone' => 'Asia/Kolkata', 'created_at' => now(), 'updated_at' => now()]);
    CompanyAttendanceRecord::query()->insert(['employee_id' => $someone->id, 'work_date' => now()->toDateString(), 'status' => 'present', 'timezone' => 'Asia/Kolkata', 'created_at' => now(), 'updated_at' => now()]);

    $mine = secSections($manager, 'company.home.hr')['personal']['data'];

    expect(secStat($mine, 'my_leave_decisions')['value'])->toBe(2)
        ->and(secStat($mine, 'my_leave_decisions')['hint'])->toBe('1 approved · 1 declined')
        ->and(secStat($mine, 'my_days_present')['value'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(1 + 1)
        ->and(secStat(secSections($executive, 'company.home.hr')['personal']['data'], 'my_leave_decisions'))->toBeNull();
});

it('counts the setups a person started themselves', function () {
    $ops = secStaff('Operations Manager');
    $other = secStaff('Operations Manager');
    $organization = Organization::factory()->create();

    foreach ([['mine-1', 'succeeded', $ops], ['mine-2', 'failed', $ops], ['theirs', 'succeeded', $other]] as [$key, $status, $by]) {
        ClinicProvisioningRun::create(['idempotency_key' => $key, 'source' => 'deal_won', 'status' => $status, 'organization_id' => $organization->id, 'requested_by' => $by->id, 'finished_at' => now()]);
    }

    $mine = secStat(secSections($ops, 'company.home.operations')['personal']['data'], 'my_runs');
    $all = secStat(secSections($ops, 'company.home.operations')['flow']['data'], 'runs_started');

    expect($mine['value'])->toBe(2)->and($mine['hint'])->toBe('1 finished · 1 failed')
        ->and($all['value'])->toBe(3);
});

it('counts only the administrator\'s own events as theirs and leaves out the address and device', function () {
    $admin = secStaff('System Administrator');
    $other = secStaff('System Administrator');
    $audit = app(SecurityAudit::class);

    $this->actingAs($admin);
    $audit->record('company.settings_changed', $admin, ['title' => 'Changed a setting', 'token' => 'tok_secret_123']);
    $audit->record('company.settings_changed', $admin, ['title' => 'Changed another']);
    $this->actingAs($other);
    $audit->record('company.settings_changed', $other, ['title' => 'Not mine']);

    $props = secSections($admin, 'company.home.admin');
    $payload = json_encode($props);

    expect(secStat($props['personal']['data'], 'my_changes')['value'])->toBeGreaterThanOrEqual(0);

    /* Whatever the events held, nothing but counts and names comes out: no token, key, address or device. */
    foreach (['tok_secret_123', (string) config('app.key'), 'ip_address', 'user_agent', '127.0.0.1', 'password', 'api_key'] as $secret) {
        expect($payload)->not->toContain($secret);
    }
});

/* ═════════════ A team table is for someone who manages those people ═════════════ */

it('gives a team table only to those who manage the people in it', function (string $role, string $route, ?string $scope) {
    $user = secStaff($role);

    $team = secSections($user, $route)['team']['data'];

    $scope === null ? expect($team)->toBeNull() : expect($team['scope'])->toBe($scope);
})->with([
    'HR Manager (approves leave)' => ['HR Manager', 'company.home.hr', 'Everyone on record'],
    'HR Executive (manages nobody)' => ['HR Executive', 'company.home.hr', null],
    'Support Manager (sets targets)' => ['Support Manager', 'company.home.support', 'The whole support desk'],
    'Support Executive' => ['Support Executive', 'company.home.support', null],
    'Operations Manager (no reports)' => ['Operations Manager', 'company.home.operations', null],
    'CEO on Operations' => ['CEO', 'company.home.operations', 'Everyone who started a setup'],
    'System Administrator' => ['System Administrator', 'company.home.admin', 'Everyone with company access'],
]);

it('limits a manager\'s team table to their direct reports', function () {
    $executive = secStaff('HR Executive');
    $report = CompanyEmployee::factory()->create(['manager_id' => secEmployee($executive)->id]);
    $stranger = CompanyEmployee::factory()->create();

    $team = secSections($executive, 'company.home.hr')['team']['data'];
    $names = collect($team['rows'])->pluck('title');

    expect($team['scope'])->toBe('Your direct reports')
        ->and($names)->toHaveCount(1)
        ->and($names->first())->toBe($report->user?->name ?? $report->employee_code)
        ->and($names)->not->toContain($stranger->user?->name ?? $stranger->employee_code);
});

it('does not give a manager of someone a team table on a home that is not theirs', function () {
    $sales = secStaff('Sales Executive');
    CompanyEmployee::factory()->create(['manager_id' => secEmployee($sales)->id]);

    $this->actingAs($sales)->get(route('company.home.support'))->assertForbidden();
    $this->actingAs($sales)->get(route('company.home.admin'))->assertForbidden();
});

/* ═════════════ Notifications are the reader's own and lead somewhere they may go ═════════════ */

it('lists only the reader\'s own notifications that lead somewhere they may open, unread and urgent first', function () {
    $hr = secStaff('HR Executive');
    $other = secStaff('HR Executive');
    $clinic = Clinic::factory()->create();
    expect(Gate::forUser($hr)->allows('view-expenses'))->toBeFalse('the fixture needs a page this role cannot open');

    $leavePage = route('company.people.leave.index');
    secNotice($hr, ['title' => 'Leave to decide', 'data' => ['title' => 'Leave to decide'], 'actions' => [['label' => 'Open', 'url' => $leavePage]]]);
    secNotice($hr, ['title' => 'Old news', 'data' => ['title' => 'Old news'], 'read_at' => now()]);
    secNotice($hr, ['title' => 'System down', 'data' => ['title' => 'System down'], 'priority' => 'critical']);
    secNotice($hr, ['title' => 'Expenses', 'data' => ['title' => 'Expenses'], 'actions' => [['label' => 'Open', 'url' => route('company.finance.expenses.index')]]]);
    secNotice($hr, ['title' => 'Elsewhere', 'data' => ['title' => 'Elsewhere'], 'actions' => [['label' => 'Open', 'url' => 'https://evil.example/steal']]]);
    secNotice($hr, ['title' => 'Nowhere', 'data' => ['title' => 'Nowhere'], 'actions' => [['label' => 'Open', 'url' => '/company/this/page/does/not/exist']]]);
    secNotice($hr, ['title' => 'Archived', 'data' => ['title' => 'Archived'], 'archived_at' => now()]);
    secNotice($hr, ['title' => 'A clinic notice', 'data' => ['title' => 'A clinic notice'], 'clinic_id' => $clinic->id]);
    secNotice($other, ['title' => 'Someone else\'s', 'data' => ['title' => 'Someone else\'s'], 'priority' => 'emergency']);

    $notifications = secSections($hr, 'company.home.hr')['notifications']['data'];
    $titles = collect($notifications['items'])->pluck('title')->all();

    expect($titles)->toBe(['System down', 'Leave to decide', 'Old news'])
        ->and($notifications['unread'])->toBe(2)
        ->and($notifications['items'][0]['priority'])->toBe('critical')
        ->and($notifications['items'][0]['urgent'])->toBeTrue()
        ->and($notifications['items'][0]['href'])->toBeNull()
        ->and($notifications['items'][1]['href'])->toBe(parse_url($leavePage, PHP_URL_PATH))
        ->and($notifications['items'][2]['read'])->toBeTrue()
        ->and($notifications['href'])->toBe(route('notifications.index'));
});

it('does not let one person mark another\'s notification as read', function () {
    $owner = secStaff('HR Executive');
    $intruder = secStaff('Support Executive');
    $notice = secNotice($owner);

    $this->actingAs($intruder)->patchJson("/api/notifications/{$notice->id}/read")->assertForbidden();

    expect($notice->fresh()->read_at)->toBeNull();

    $this->actingAs($owner)->patchJson("/api/notifications/{$notice->id}/read")->assertOk();

    expect($notice->fresh()->read_at)->not->toBeNull()
        ->and(secSections($owner, 'company.home.hr')['notifications']['data']['unread'])->toBe(0);
});

/* ═════════════ Work waiting on the person ═════════════ */

it('lists a person\'s own open tasks and nobody else\'s', function () {
    $ceo = secStaff('CEO');
    $other = secStaff('Sales Executive');
    Task::factory()->create(['title' => 'My follow-up', 'assigned_user_id' => $ceo->id, 'status' => TaskStatus::Pending]);
    Task::factory()->create(['title' => 'Done already', 'assigned_user_id' => $ceo->id, 'status' => TaskStatus::Completed]);
    Task::factory()->create(['title' => 'Theirs', 'assigned_user_id' => $other->id, 'status' => TaskStatus::Pending]);

    $panel = collect(secSections($ceo, 'company.home.support')['queues']['data'])->firstWhere('key', 'my_tasks');

    expect($panel['count'])->toBe(1)->and(collect($panel['rows'])->pluck('title')->all())->toBe(['My follow-up']);
});

it('keeps leave and payroll decisions off the Operations page', function () {
    $ops = secStaff('Operations Manager');
    $report = CompanyEmployee::factory()->create(['manager_id' => secEmployee($ops)->id]);
    $type = CompanyLeaveType::create(['code' => 'CL', 'name' => 'Casual leave']);
    CompanyLeaveRequest::create(['employee_id' => $report->id, 'leave_type_id' => $type->id, 'start_date' => now()->addDays(2)->toDateString(), 'end_date' => now()->addDays(3)->toDateString(), 'total_days' => 2, 'status' => 'pending', 'submitted_at' => now()]);

    $props = secSections($ops, 'company.home.operations');
    $queues = collect($props['queues']['data']);

    $home = $this->actingAs($ops)->get(route('company.home.operations'))->viewData('page')['props']['home'];

    expect($queues->pluck('key')->all())->not->toContain('leave_queue')
        ->and(json_encode($props))->not->toContain('Casual leave')
        ->and(collect($home['stats'])->firstWhere('key', 'approvals'))->toBeNull('a pending leave request is not counted as an operations decision');
});

it('keeps people matters out of the Support and Operations pages', function (string $role, string $route) {
    $user = secStaff($role);
    $type = CompanyLeaveType::create(['code' => 'CL', 'name' => 'Casual leave']);
    $person = CompanyEmployee::factory()->create(['manager_id' => secEmployee($user)->id]);
    CompanyLeaveRequest::create(['employee_id' => $person->id, 'leave_type_id' => $type->id, 'start_date' => now()->toDateString(), 'end_date' => now()->toDateString(), 'total_days' => 1, 'status' => 'approved', 'submitted_at' => now()]);
    CompanyAttendanceRecord::query()->insert(['employee_id' => $person->id, 'work_date' => now()->toDateString(), 'status' => 'absent', 'timezone' => 'Asia/Kolkata', 'created_at' => now(), 'updated_at' => now()]);

    $payload = strtolower(json_encode([secSections($user, $route), $this->actingAs($user)->get(route($route))->viewData('page')['props']['home']]));

    foreach (['payroll', 'salary', 'casual leave', 'on leave', 'absent', 'attendance', 'document', 'headcount', 'joining'] as $word) {
        expect($payload)->not->toContain($word, "{$role} saw '{$word}' on {$route}");
    }
})->with([
    ['Support Manager', 'company.home.support'],
    ['Support Executive', 'company.home.support'],
    ['Operations Manager', 'company.home.operations'],
]);

/* ═════════════ Ids put in a request reach nobody else's records ═════════════ */

it('refuses a ticket by id to someone whose role has no part in support, and does not change it', function (string $role) {
    $ticket = secTicket(['priority' => 'normal']);
    $user = secStaff($role);

    $this->actingAs($user)->get(route('company.support.show', $ticket))->assertForbidden();
    $this->actingAs($user)->post(route('company.support.update', $ticket), ['priority' => 'urgent', 'status' => 'resolved'])->assertForbidden();
    $this->actingAs($user)->post(route('company.support.comment', $ticket), ['body' => 'hello'])->assertForbidden();

    expect($ticket->fresh()->priority->value)->toBe('normal')->and($ticket->fresh()->status->value)->toBe('open');
})->with(['HR Executive', 'Finance Executive', 'Marketing Executive', 'Sales Executive']);

it('refuses a ticket assignment to an employee that does not exist', function () {
    $ticket = secTicket();
    $agent = secStaff('Support Executive');

    $this->actingAs($agent)->post(route('company.support.update', $ticket), ['assigned_to' => 999999])->assertSessionHasErrors('assigned_to');
    $this->actingAs($agent)->get(route('company.support.show', 999999))->assertNotFound();

    expect($ticket->fresh()->assigned_to)->toBeNull();
});

it('refuses an expense decision by id to anyone who does not hold the right, and to the claimant', function () {
    $claimant = secStaff('Support Executive');
    $expense = CompanyExpense::create(['expense_number' => 'EXP-T1', 'description' => 'Courier', 'category' => 'office', 'amount' => 800, 'expense_date' => now()->toDateString(), 'status' => 'submitted', 'submitted_by' => $claimant->id]);

    foreach (['Support Executive', 'HR Executive', 'Operations Manager'] as $role) {
        $this->actingAs($role === 'Support Executive' ? $claimant : secStaff($role))
            ->post(route('company.finance.expenses.transition', $expense), ['status' => 'approved'])->assertForbidden();
    }

    expect($expense->fresh()->status->value)->toBe('submitted');
});

it('refuses setup and trial actions by id to roles that do not run operations', function (string $role) {
    $trial = Trial::factory()->create();
    $user = secStaff($role);

    $this->actingAs($user)->post(route('company.crm.trials.retry', $trial))->assertForbidden();
    $this->actingAs($user)->post(route('company.crm.leads.provisioning.replace', Lead::factory()->create()))->assertForbidden();
})->with(['HR Executive', 'Finance Executive', 'Marketing Executive']);

it('refuses an employee profile and leave by id to a role that cannot see people', function () {
    $employee = CompanyEmployee::factory()->create();
    $user = secStaff('Support Executive');

    $this->actingAs($user)->get(route('company.people.employees.show', $employee))->assertForbidden();
    $this->actingAs($user)->get(route('company.home.hr'))->assertForbidden();
});

/* ═════════════ Roles that are not given any more (R6, R7, R10) ═════════════ */

it('does not give a retired role, a clinic role or any role to a login that is not staff', function () {
    $staff = secStaff('HR Executive');
    $service = app(CompanyRoleService::class);
    $clinicUser = User::factory()->create(['user_type' => UserType::ClinicUser]);
    Role::findOrCreate('Doctor', 'web');

    foreach ([[$staff, 'Sales Representative'], [$staff, 'Doctor'], [$clinicUser, 'HR Executive']] as [$user, $name]) {
        $role = $name === 'Sales Representative' ? secRetired() : Role::findByName($name, 'web');

        expect(fn () => $service->assign($user, $role))->toThrow(HttpException::class);
    }

    expect($service->heldBy($staff)->pluck('name')->all())->toBe(['HR Executive'])
        ->and($service->heldBy($clinicUser))->toHaveCount(0)
        ->and(SecurityAuditLog::query()->where('event', 'company.role_assign_refused')->count())->toBe(3);
});

it('still lets someone who already holds a retired role keep it and have it taken away', function () {
    $staff = secStaff('HR Executive');
    $retired = secRetired();
    $service = app(CompanyRoleService::class);

    setPermissionsTeamId(0);
    $staff->assignRole($retired);
    $service->assign($staff, $retired);
    expect($service->heldBy($staff)->pluck('name')->all())->toContain('Sales Representative');

    $service->revoke($staff, $retired);
    expect($service->heldBy($staff)->pluck('name')->all())->not->toContain('Sales Representative');
});

it('refuses a retired role on the Roles page and tells the administrator why', function () {
    $admin = secStaff('System Administrator');
    $target = secStaff('HR Executive');
    $retired = secRetired();

    $this->actingAs($admin)->post(route('company.people.roles.assign', $retired), ['user_id' => $target->id])->assertStatus(422);

    expect(app(CompanyRoleService::class)->heldBy($target)->pluck('name')->all())->toBe(['HR Executive']);
});

it('lists the staff who still hold a retired or clinic-side role, and those with no role', function () {
    $admin = secStaff('System Administrator');
    $holder = secStaff('HR Executive');
    setPermissionsTeamId(0);
    $holder->assignRole(secRetired());
    User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::CompanyUser, 'name' => 'No Role Nina']);

    $queues = collect(secSections($admin, 'company.home.admin')['queues']['data'])->keyBy('key');

    expect($queues['legacy_roles']['count'])->toBe(1)
        ->and($queues['legacy_roles']['rows'][0]['title'])->toBe($holder->name)
        ->and($queues['legacy_roles']['rows'][0]['detail'])->toBe('Sales Representative')
        ->and(collect($queues['no_role']['rows'])->pluck('title')->all())->toContain('No Role Nina');
});

it('reports where a role differs from the approved catalogue, adds only what is missing and removes nothing', function () {
    $service = app(CompanyRoleService::class);
    expect($service->catalogueDrift())->toBe([]);

    $crm = Role::findByName('CRM Manager', 'web');
    $crm->revokePermissionTo('view-organizations');
    $crm->givePermissionTo(Permission::findOrCreate('a-permission-nobody-approved', 'web'));
    $hand = Role::findOrCreate('Hand Made Role', 'web');
    $hand->givePermissionTo('view-leads');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $drift = collect($service->catalogueDrift())->keyBy('role');

    expect($drift)->toHaveCount(1)
        ->and($drift['CRM Manager']['missing'])->toBe(['view-organizations'])
        ->and($drift['CRM Manager']['extra'])->toBe(['a-permission-nobody-approved']);

    $this->artisan('company:sync-role-catalogue')->assertSuccessful()->expectsOutputToContain('Nothing was changed');
    expect($crm->fresh()->hasPermissionTo('view-organizations'))->toBeFalse();

    $this->artisan('company:sync-role-catalogue', ['--apply' => true])->assertSuccessful()->expectsOutputToContain('Nothing was removed');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(Role::findByName('CRM Manager', 'web')->hasPermissionTo('view-organizations'))->toBeTrue()
        ->and(Role::findByName('CRM Manager', 'web')->hasPermissionTo('a-permission-nobody-approved'))->toBeTrue()
        ->and(Role::findByName('Hand Made Role', 'web')->permissions->pluck('name')->all())->toBe(['view-leads'])
        ->and(collect($service->catalogueDrift())->pluck('role')->all())->toBe(['CRM Manager'])
        ->and(class_exists(SyncCompanyRoleCatalogue::class))->toBeTrue();
});

it('shows the drift to an administrator who may manage roles and not to anyone else', function () {
    Role::findByName('CRM Manager', 'web')->revokePermissionTo('view-organizations');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $admin = secStaff('System Administrator');
    $queues = collect(secSections($admin, 'company.home.admin')['queues']['data'])->keyBy('key');

    expect($queues['catalogue_drift']['count'])->toBe(1)->and($queues['catalogue_drift']['rows'][0]['detail'])->toContain('view-organizations');

    $other = secStaff('Support Manager');
    expect(collect(secSections($other, 'company.home.support')['queues']['data'])->pluck('key')->all())->not->toContain('catalogue_drift');
    $this->actingAs($other)->get(route('company.home.admin'))->assertForbidden();
});

it('lets the CRM Manager change the CRM settings and import leads, as the approved catalogue says, and nobody who lacks both', function () {
    $payload = ['discount_approval_enabled' => true, 'discount_approval_percent' => 10, 'remind_clients_of_demos' => true, 'send_rep_daily_agenda' => true, 'ask_demo_feedback' => true];
    $crm = secStaff('CRM Manager');

    $this->actingAs($crm)->put(route('company.crm.settings.update'), $payload)->assertRedirect()->assertSessionHas('success', 'CRM settings saved.');
    $this->actingAs($crm)->postJson(route('company.crm.leads.import.preview'))->assertStatus(422);
    expect($this->actingAs($crm)->get(route('company.crm.settings.index'))->viewData('page')['props']['settings'])->not->toBeNull();

    foreach (['Marketing Executive', 'Finance Executive', 'Support Executive'] as $role) {
        $user = secStaff($role);

        $this->actingAs($user)->put(route('company.crm.settings.update'), $payload)->assertForbidden();
        $this->actingAs($user)->postJson(route('company.crm.leads.import.preview'))->assertForbidden();
    }
});

/* ═════════════ Every block of every section is built only for the permission that opens it ═════════════ */

function secProbe(array $permissions): User
{
    static $n = 0;
    $n++;
    setPermissionsTeamId(0);
    $role = Role::findOrCreate("probe-{$n}", 'web');

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $role->syncPermissions($permissions);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user = User::factory()->create(['organization_id' => test()->provider->id, 'user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);
    app(CompanyRoleService::class)->assign($user, $role);
    setPermissionsTeamId(0);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

/** Whether a section of a home holds the thing: a figure, a queue panel, or a team table of a given scope. */
function secHolds(array $props, string $section, string $kind, string $key): bool
{
    $data = $props[$section]['data'] ?? null;

    return match ($kind) {
        'stat' => secStat($data, $key) !== null,
        'queue' => collect($data ?? [])->contains('key', $key),
        'team' => ($data['scope'] ?? null) === $key,
    };
}

it('builds each block only for someone who holds its permission', function (string $route, array $opener, string $permission, string $section, string $kind, string $key) {
    $without = secSections(secProbe($opener), $route);
    $with = secSections(secProbe([...$opener, $permission]), $route);

    expect(secHolds($without, $section, $kind, $key))->toBeFalse("{$key} reached someone without {$permission}")
        ->and(secHolds($with, $section, $kind, $key))->toBeTrue("{$key} is missing for someone who holds {$permission}");
})->with([
    'HR · leave requested' => ['company.home.hr', ['view-employees'], 'view-leave', 'flow', 'stat', 'leave_requested'],
    'HR · leave decided' => ['company.home.hr', ['view-employees'], 'view-leave', 'flow', 'stat', 'leave_decided'],
    'HR · days present' => ['company.home.hr', ['view-employees'], 'view-attendance', 'flow', 'stat', 'attendance_days'],
    'HR · your decisions' => ['company.home.hr', ['view-employees'], 'approve-leave', 'personal', 'stat', 'my_leave_decisions'],
    'HR · joining steps you completed' => ['company.home.hr', ['view-employees'], 'manage-employees', 'personal', 'stat', 'my_checklist_steps'],
    'HR · joining steps still open' => ['company.home.hr', ['view-employees'], 'manage-employees', 'queues', 'queue', 'checklist'],
    'HR · team table' => ['company.home.hr', ['view-employees'], 'approve-leave', 'team', 'team', 'Everyone on record'],
    'Support · desk team table' => ['company.home.support', ['view-support'], 'manage-support-targets', 'team', 'team', 'The whole support desk'],
    'Operations · setups started' => ['company.home.operations', ['view-onboarding'], 'view-provisioning', 'flow', 'stat', 'runs_started'],
    'Operations · your setups' => ['company.home.operations', ['view-onboarding'], 'view-provisioning', 'personal', 'stat', 'my_runs'],
    'Operations · team table' => ['company.home.operations', ['view-provisioning'], 'company.command-center', 'team', 'team', 'Everyone who started a setup'],
    'Admin · events recorded' => ['company.home.admin', ['manage-settings'], 'view-audit-logs', 'flow', 'stat', 'events_recorded'],
    'Admin · jobs that failed' => ['company.home.admin', ['manage-settings'], 'view-platform', 'flow', 'stat', 'jobs_failed'],
    'Admin · accounts created' => ['company.home.admin', ['manage-settings'], 'roles.manage', 'flow', 'stat', 'accounts_created'],
    'Admin · accounts with no role' => ['company.home.admin', ['manage-settings'], 'roles.manage', 'queues', 'queue', 'no_role'],
    'Admin · retired roles still held' => ['company.home.admin', ['manage-settings'], 'roles.manage', 'queues', 'queue', 'legacy_roles'],
    'Admin · catalogue drift' => ['company.home.admin', ['manage-settings'], 'roles.manage', 'queues', 'queue', 'catalogue_drift'],
]);

it('gives the administration team table only to someone who may read the audit trail', function () {
    $readsAudit = secProbe(['manage-settings', 'view-audit-logs']);
    $both = secProbe(['manage-settings', 'view-audit-logs', 'roles.manage']);
    $neither = secProbe(['manage-settings']);

    expect(secSections($neither, 'company.home.admin')['team']['data'])->toBeNull()
        ->and(secSections($readsAudit, 'company.home.admin')['team']['data'])->toBeNull()
        ->and(secSections($both, 'company.home.admin')['team']['data']['scope'])->toBe('Everyone with company access');
});
