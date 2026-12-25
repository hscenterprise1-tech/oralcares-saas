<?php

declare(strict_types=1);

use App\Models\ClinicProvisioningRun;
use App\Models\CompanyAttendanceRecord;
use App\Models\CompanyEmployee;
use App\Models\CompanyEmployeeDocument;
use App\Models\CompanyJobOpening;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanyLeaveType;
use App\Models\CompanySupportSlaTarget;
use App\Models\CompanySupportTicket;
use App\Models\Organization;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Services\CommandCenter\SaasOperationsService;
use App\Services\CompanyRoleService;
use App\Services\People\AttendanceService;
use App\Support\Company\CompanyHome;
use App\Support\Company\CompanyRoleCatalogue;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/*
 * The role homes (Phase 4): People, Support and customers, Operations. Each role lands on a page it can open; each block
 * exists only for someone who holds its permission (absent from the payload, not hidden); the figures equal the pages
 * they open; and nobody outside the role gets the page.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->provider = Organization::factory()->provider()->create();
});

function homeStaff(string $roleName): User
{
    setPermissionsTeamId(0);
    $user = User::factory()->create(['organization_id' => test()->provider->id, 'user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);
    app(CompanyRoleService::class)->assign($user, Role::findByName($roleName, 'web'));
    setPermissionsTeamId(0);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

/** @return array<string, mixed> the home payload the page was sent */
function homeProps(User $user, string $route): array
{
    return test()->actingAs($user)->get(route($route))->assertOk()->viewData('page')['props']['home'];
}

function homeStat(array $home, string $key): ?array
{
    return collect($home['stats'])->firstWhere('key', $key);
}

it('lands every role on a home it can open, and gives People, Support and Operations their own', function (string $role) {
    $user = homeStaff($role);
    $expected = CompanyRoleCatalogue::roles()[$role]['home'];

    expect(app(CompanyHome::class)->routeName($user))->toBe($expected);

    $this->actingAs($user)->get(route($expected))->assertOk();
})->with(fn () => array_keys(CompanyRoleCatalogue::roles()));

it('puts the roles of the three new homes on them', function (string $role, string $home) {
    expect(app(CompanyHome::class)->routeName(homeStaff($role)))->toBe($home);
})->with([
    ['HR Manager', 'company.home.hr'],
    ['HR Executive', 'company.home.hr'],
    ['Support Manager', 'company.home.support'],
    ['Support Executive', 'company.home.support'],
    ['Operations Manager', 'company.home.operations'],
    ['System Administrator', 'company.home.admin'],
    ['CEO', 'company.dashboard'],
    ['Super Admin', 'company.dashboard'],
]);

it('keeps the executive dashboard for the master admin and still opens it for the Operations Manager', function () {
    $master = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::MasterAdmin]);

    expect(app(CompanyHome::class)->routeName($master))->toBe('company.dashboard');

    $this->actingAs(homeStaff('Operations Manager'))->get(route('company.dashboard'))->assertOk();
});

it('refuses each home to roles outside it, a person with no role, a clinic user and a guest', function (string $role, string $route) {
    $this->actingAs(homeStaff($role))->get(route($route))->assertForbidden();
})->with([
    ['Sales Executive', 'company.home.hr'],
    ['Finance Executive', 'company.home.hr'],
    ['Marketing Executive', 'company.home.support'],
    ['Finance Executive', 'company.home.support'],
    ['HR Executive', 'company.home.support'],
    ['Support Executive', 'company.home.hr'],
    ['Support Executive', 'company.home.operations'],
    ['Sales Executive', 'company.home.operations'],
    ['HR Manager', 'company.home.operations'],
]);

it('refuses the homes to a company user with no role, a clinic user and a guest', function (string $route) {
    $nobody = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::CompanyUser]);
    $clinic = User::factory()->create(['user_type' => UserType::ClinicUser]);

    $this->actingAs($nobody)->get(route($route))->assertForbidden();
    $this->actingAs($clinic)->get(route($route))->assertForbidden();
    auth()->logout();
    $this->get(route($route))->assertRedirect();
})->with(['company.home.hr', 'company.home.support', 'company.home.operations']);

/* ═════════════ People ═════════════ */

it('builds each People block only for the permission it is read under', function () {
    CompanyJobOpening::create(['title' => 'Receptionist', 'positions' => 1, 'status' => 'open']);
    PayrollPeriod::query()->create(['code' => '2026-11', 'label' => 'November 2026', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'status' => 'pending_approval', 'total_gross' => 1000, 'total_deductions' => 100, 'total_net' => 900, 'entry_count' => 1]);

    $manager = homeProps(homeStaff('HR Manager'), 'company.home.hr');
    $executive = homeProps(homeStaff('HR Executive'), 'company.home.hr');
    $keys = fn (array $home) => collect($home['stats'])->pluck('key')->all();

    expect($keys($manager))->toContain('headcount', 'on_leave_today', 'leave_pending', 'attendance_today', 'hiring')
        /* Payroll is read under view-payroll: the executive does not hold it, so the block is not in the payload at all. */
        ->and($keys($manager))->toContain('payroll')
        ->and($keys($executive))->not->toContain('payroll')
        ->and(json_encode($executive))->not->toContain('Latest payroll run')
        ->and($keys($executive))->toContain('headcount', 'leave_pending');
});

it('says payroll has not started instead of inventing a status, and never shows what the role cannot read', function () {
    $manager = homeProps(homeStaff('HR Manager'), 'company.home.hr');

    expect(homeStat($manager, 'payroll'))->toBeNull()
        ->and(collect($manager['notes'])->pluck('key')->all())->toContain('payroll', 'probation');
});

it('counts leave waiting as the Leave page counts it, and who is away today', function () {
    $hr = homeStaff('HR Manager');
    $type = CompanyLeaveType::create(['code' => 'CL', 'name' => 'Casual leave']);
    $away = CompanyEmployee::factory()->create();
    $other = CompanyEmployee::factory()->create();
    $dates = ['start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addDay()->toDateString(), 'total_days' => 3, 'reason' => 'Family', 'submitted_at' => now()];

    CompanyLeaveRequest::create($dates + ['employee_id' => $away->id, 'leave_type_id' => $type->id, 'status' => 'approved']);
    CompanyLeaveRequest::create($dates + ['employee_id' => $other->id, 'leave_type_id' => $type->id, 'status' => 'pending']);
    CompanyLeaveRequest::create($dates + ['employee_id' => $other->id, 'leave_type_id' => $type->id, 'status' => 'rejected']);
    CompanyLeaveRequest::create(['start_date' => now()->addDays(10)->toDateString(), 'end_date' => now()->addDays(11)->toDateString()] + $dates + ['employee_id' => $other->id, 'leave_type_id' => $type->id, 'status' => 'approved']);

    $home = homeProps($hr, 'company.home.hr');
    $page = $this->actingAs($hr)->get(route('company.people.leave.index'))->viewData('page')['props'];

    expect(homeStat($home, 'leave_pending')['value'])->toBe($page['totals']['pending'])->toBe(1)
        ->and(homeStat($home, 'on_leave_today')['value'])->toBe(1)
        ->and(collect($home['panels'])->firstWhere('key', 'leave_queue')['count'])->toBe($page['totals']['awaiting_me']);
});

it('shows attendance exactly as the Attendance page counts it', function () {
    $hr = homeStaff('HR Manager');
    $employee = CompanyEmployee::factory()->create();
    CompanyAttendanceRecord::query()->insert(['employee_id' => $employee->id, 'work_date' => now()->toDateString(), 'status' => 'present', 'timezone' => 'Asia/Kolkata', 'created_at' => now(), 'updated_at' => now()]);

    /* Visiting a page during office hours checks the visitor in, so the page is read first and the summary after it. */
    $page = $this->actingAs($hr)->get(route('company.people.attendance.index'))->viewData('page')['props']['summary'];
    $summary = app(AttendanceService::class)->dailySummary();
    $stat = homeStat(homeProps($hr, 'company.home.hr'), 'attendance_today');

    expect($page['counts']['present'])->toBe($summary['counts']['present']);

    if ($summary['is_working_day'] === false) {
        expect($stat['value'])->toBe('Day off');
    } else {
        /* A working day, or no calendar yet (null): the count is shown, and the missing calendar is said out loud. */
        expect($stat['value'])->toBe($page['counts']['present'])->and($stat['hint'])->toContain("of {$page['headcount']} employees");

        if ($summary['is_working_day'] === null) {
            expect($stat['hint'])->toContain('no working calendar is set');
        }
    }
});

it('lists a document that is about to expire, with the employee, and leaves out one that is not', function () {
    $hr = homeStaff('HR Manager');
    $employee = CompanyEmployee::factory()->create();
    foreach ([['Passport', now()->addDays(10)], ['Licence', now()->addYear()], ['Old contract', now()->subDays(3)]] as [$title, $expires]) {
        CompanyEmployeeDocument::create(['employee_id' => $employee->id, 'title' => $title, 'category' => 'identity', 'file_path' => 'x/'.$title, 'file_name' => $title.'.pdf', 'file_size' => 1, 'expires_on' => $expires->toDateString()]);
    }

    $panel = collect(homeProps($hr, 'company.home.hr')['panels'])->firstWhere('key', 'documents');

    expect($panel['count'])->toBe(2)
        ->and(collect($panel['rows'])->pluck('title')->all())->toBe(['Old contract', 'Passport'])
        ->and($panel['rows'][0]['meta'])->toStartWith('Expired');
});

/* ═════════════ Support and customers ═════════════ */

function homeTicket(array $values = []): CompanySupportTicket
{
    static $n = 0;
    $n++;

    $createdAt = $values['created_at'] ?? null;
    unset($values['created_at']);
    $ticket = CompanySupportTicket::create($values + ['reference' => 'TKT-H'.$n, 'subject' => 'Ticket '.$n, 'status' => 'open', 'priority' => 'normal', 'reporter_name' => 'Dr Rao', 'category' => 'access']);

    if ($createdAt) {
        $ticket->forceFill(['created_at' => $createdAt])->save();
    }

    return $ticket;
}

it('counts tickets as the support desk counts them', function () {
    homeTicket();
    homeTicket(['priority' => 'urgent']);
    homeTicket(['status' => 'resolved', 'resolved_at' => now()]);
    $agent = homeStaff('Support Manager');
    homeTicket(['assigned_to' => CompanyEmployee::query()->where('user_id', $agent->id)->value('id')]);

    $home = homeProps($agent, 'company.home.support');
    $summary = $this->actingAs($agent)->get(route('company.support.index'))->viewData('page')['props']['summary'];

    expect(homeStat($home, 'open_tickets')['value'])->toBe($summary['open'])->toBe(3)
        ->and(homeStat($home, 'open_tickets')['hint'])->toBe("{$summary['unassigned']} unassigned · {$summary['urgent']} urgent")
        ->and(collect($home['panels'])->firstWhere('key', 'unassigned')['count'])->toBe($summary['unassigned'])
        ->and(collect($home['panels'])->firstWhere('key', 'mine')['count'])->toBe(1);
});

it('says plainly that no support target exists, and shows overdue only once one does', function () {
    $agent = homeStaff('Support Manager');
    homeTicket(['resolution_due_at' => now()->subHour()]);

    $without = homeProps($agent, 'company.home.support');

    expect(homeStat($without, 'sla_overdue'))->toBeNull()
        ->and(collect($without['notes'])->pluck('key')->all())->toContain('sla', 'csat');

    CompanySupportSlaTarget::query()->create(['priority' => 'normal', 'first_response_minutes' => 60, 'resolution_minutes' => 480]);

    expect(homeStat(homeProps($agent, 'company.home.support'), 'sla_overdue')['value'])->toBe(1);
});

it('takes the median first reply from tickets that have one, over the last thirty days only', function () {
    $agent = homeStaff('Support Manager');
    foreach ([10, 30, 50] as $minutes) {
        homeTicket(['first_responded_at' => now()->subDays(2)->addMinutes($minutes), 'created_at' => now()->subDays(2)]);
    }
    homeTicket(['first_responded_at' => now()->subDays(60)->addMinutes(5000), 'created_at' => now()->subDays(60)]);

    expect(homeStat(homeProps($agent, 'company.home.support'), 'first_response')['value'])->toBe('30 min');
});

it('shows customers in setup and renewals only to those who hold those permissions, and never counts a book the viewer cannot see', function () {
    $executive = homeProps(homeStaff('Support Executive'), 'company.home.support');
    $keys = collect($executive['stats'])->pluck('key')->all();

    /* The Support Executive holds view-support and the customer read set, but neither view-onboarding nor view-renewals. */
    expect($keys)->toContain('open_tickets')->not->toContain('in_setup')->not->toContain('renewals_30');

    $manager = homeProps(homeStaff('Customer Success Manager'), 'company.home.support');
    expect(collect($manager['stats'])->pluck('key')->all())->toContain('in_setup', 'renewals_30', 'at_risk');
});

it('withholds whole-book customer counts from someone whose scope is narrower, and says so', function () {
    $user = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);
    setPermissionsTeamId(0);
    foreach (['view-support', 'view-onboarding', 'view-organizations'] as $permission) {
        $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $home = homeProps($user, 'company.home.support');

    expect(collect($home['stats'])->pluck('key')->all())->not->toContain('in_setup')->not->toContain('at_risk')
        ->and(collect($home['notes'])->pluck('key')->all())->toContain('scope');
});

/* ═════════════ Operations ═════════════ */

it('shows the operations blocks the way the Command Center reads them, under the same permissions', function () {
    $home = homeProps(homeStaff('Operations Manager'), 'company.home.operations');
    $provisioning = app(SaasOperationsService::class)->provisioning();
    $keys = collect($home['stats'])->pluck('key')->all();

    expect(homeStat($home, 'provisioning_failed')['value'])->toBe($provisioning['failed_open'])
        ->and($keys)->toContain('provisioning_failed', 'in_setup', 'usage_limits', 'trials_ending', 'suspended')
        /* view-platform belongs to the system administrator, not the Operations Manager. */
        ->and($keys)->not->toContain('health');

    $admin = homeProps(homeStaff('System Administrator'), 'company.home.operations');
    expect(collect($admin['stats'])->pluck('key')->all())->toContain('health')->not->toContain('in_setup');
});

it('lists a failed setup run with the stage it stopped at', function () {
    $organization = Organization::factory()->customer()->create(['name' => 'Harbour Physio Group']);
    ClinicProvisioningRun::create(['idempotency_key' => 'home-1', 'source' => 'deal_won', 'status' => 'failed', 'organization_id' => $organization->id, 'current_stage' => 'owner_invitation', 'attempts' => 3, 'last_error' => 'Mail server refused the invitation', 'finished_at' => now()]);

    $home = homeProps(homeStaff('Operations Manager'), 'company.home.operations');
    $panel = collect($home['panels'])->firstWhere('key', 'provisioning');

    expect(homeStat($home, 'provisioning_failed')['value'])->toBe(1)
        ->and($panel['rows'][0]['title'])->toBe('Harbour Physio Group')
        ->and($panel['rows'][0]['detail'])->toContain('owner invitation')
        ->and($panel['rows'][0]['meta'])->toContain('Mail server refused');
});

/* ═════════════ System administration, and the designations inside a department ═════════════ */

it('gives the System Administrator an administration home, and nobody outside administration one', function () {
    $user = homeStaff('System Administrator');

    expect(app(CompanyHome::class)->routeName($user))->toBe('company.home.admin');

    $home = homeProps($user, 'company.home.admin');
    $keys = collect($home['stats'])->pluck('key')->all();

    expect($keys)->toContain('health', 'staff_accounts')
        ->and(collect($home['panels'])->pluck('key')->all())->toContain('attention', 'activity');

    foreach (['Sales Executive', 'Finance Executive', 'HR Manager', 'Support Manager', 'Marketing Manager'] as $role) {
        $this->actingAs(homeStaff($role))->get(route('company.home.admin'))->assertForbidden();
    }
});

it('counts staff accounts that can sign in and open nothing, and shows the count only to whoever manages roles', function () {
    User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::CompanyUser]);
    $admin = homeStaff('System Administrator');

    $stat = homeStat(homeProps($admin, 'company.home.admin'), 'staff_accounts');

    expect($stat['value'])->toBe(2)->and($stat['hint'])->toContain('1 with no role');

    $ceo = homeProps(homeStaff('CEO'), 'company.home.admin');
    expect(homeStat($ceo, 'staff_accounts'))->not->toBeNull();

    /* Platform checks need view-platform: an administrator without it sees the integrations and is told what is missing. */
    $custom = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::CompanyUser]);
    setPermissionsTeamId(0);
    $custom->givePermissionTo(Permission::findOrCreate('view-integrations', 'web'));
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $home = homeProps($custom, 'company.home.admin');

    expect(homeStat($home, 'health'))->toBeNull()->and(homeStat($home, 'staff_accounts'))->toBeNull()
        ->and(collect($home['notes'])->pluck('key')->all())->toContain('platform');
});

it('shows a Support Manager how the desk\'s open work is spread, and an executive only their own', function () {
    $manager = homeStaff('Support Manager');
    $executive = homeStaff('Support Executive');
    $executiveId = CompanyEmployee::query()->where('user_id', $executive->id)->value('id');
    homeTicket(['assigned_to' => $executiveId]);
    homeTicket(['assigned_to' => $executiveId]);

    $team = collect(homeProps($manager, 'company.home.support')['panels'])->firstWhere('key', 'team_load');
    $own = collect(homeProps($executive, 'company.home.support')['panels'])->pluck('key')->all();

    expect($team['rows'][0]['meta'])->toBe('2 open')
        ->and($team['rows'][0]['title'])->toBe($executive->name)
        ->and($own)->not->toContain('team_load')->and($own)->toContain('mine');
});
