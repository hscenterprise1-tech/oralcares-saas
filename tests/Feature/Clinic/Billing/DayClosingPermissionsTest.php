<?php

use App\BranchStatus;
use App\ClinicPermission;
use App\ClinicRole;
use App\Models;
use App\Services\ClinicContext;
use App\Services\Staff\ClinicCustomAccess;
use App\Services\Staff\ClinicRolePermissions;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\ReceptionFixture;

/*
 * Closing the day has its own permissions: seeing it, doing it, and reviewing
 * it. Taking payments gives none of them. Every step of a closing's life is in
 * the security audit with the figures it replaced.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 18:00', 'Asia/Kolkata'));
    $this->withoutMiddleware(ThrottleRequests::class);
    setPermissionsTeamId(null);
    foreach (ClinicPermission::cases() as $permission) {
        Permission::firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
    }
    foreach (ClinicRole::cases() as $role) {
        Role::firstOrCreate(['name' => $role->value, 'guard_name' => 'web', 'branch_id' => null])->syncPermissions($role->permissions());
    }
    $this->f = ReceptionFixture::make('day-closing-permissions');
    $this->owner = [$this->f->owner, $this->f->session];
});

/** A signed-in request as one login, with fresh permission answers. */
function asLogin(array $login): mixed
{
    $test = test();
    app()->forgetScopedInstances();
    foreach (app('router')->getRoutes() as $route) {
        $route->flushController();
    }
    app('auth')->forgetGuards();
    ClinicRolePermissions::flush();
    $test->flushSession();

    return $test->actingAs($login[0]->fresh())->withSession($login[1]);
}

/** Staff with a record to be named as the closer or approver. */
function employedAs(ReceptionFixture $f, ClinicRole $role, string $name): array
{
    $login = $f->memberWithRole($role);
    Models\ClinicEmployee::create(['clinic_id' => $f->clinic->id, 'user_id' => $login[0]->id, 'name' => $name, 'email' => $login[0]->email, 'status' => 'active']);

    return $login;
}

function grantRole(ReceptionFixture $f, ClinicRole $role, ClinicPermission $permission, bool $granted = true): void
{
    app(ClinicRolePermissions::class)->set($f->clinic, $role, $permission, $granted, $f->owner);
}

$close = fn (array $login, array $data = []) => asLogin($login)->postJson('/clinic/reception/day-closing', ['date' => '2026-10-15', 'counted_cash' => 0, ...$data]);
$look = fn (array $login) => asLogin($login)->getJson('/clinic/reception/day-closing?date=2026-10-15');

test('taking payments gives billing staff no day closing until the owner grants it, and revoking takes it away', function () use ($close, $look) {
    $billing = employedAs($this->f, ClinicRole::BillingStaff, 'Biller');
    $look($billing)->assertForbidden();
    $close($billing)->assertForbidden();
    asLogin($billing)->get('/clinic/billing')->assertOk()->assertInertia(fn ($page) => $page->where('links.closing', null));

    grantRole($this->f, ClinicRole::BillingStaff, ClinicPermission::DayClosingView);
    $look($billing)->assertOk()->assertJsonPath('can.perform', false)->assertJsonPath('review', null);
    $close($billing)->assertForbidden();

    grantRole($this->f, ClinicRole::BillingStaff, ClinicPermission::DayClosingPerform);
    $close($billing)->assertCreated();

    grantRole($this->f, ClinicRole::BillingStaff, ClinicPermission::DayClosingView, false);
    grantRole($this->f, ClinicRole::BillingStaff, ClinicPermission::DayClosingPerform, false);
    $look($billing)->assertForbidden();
});

test('the desk keeps day closing, and the owner can take it away', function () use ($close, $look) {
    $desk = employedAs($this->f, ClinicRole::Receptionist, 'Desk');
    $look($desk)->assertOk()->assertJsonPath('can.perform', true)->assertJsonPath('review', null);

    grantRole($this->f, ClinicRole::Receptionist, ClinicPermission::DayClosingPerform, false);
    $close($desk)->assertForbidden();
    $look($desk)->assertOk();
});

test('a custom role closes only with the permission', function () use ($close, $look) {
    $login = employedAs($this->f, ClinicRole::BillingStaff, 'Accounts');
    $membership = Models\ClinicMembership::query()->withoutGlobalScopes()->findOrFail($login[1][ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID]);
    $access = app(ClinicCustomAccess::class);
    $role = $access->create($this->f->clinic, 'Cash keeper', null, $this->f->owner);
    $access->setPermission($role, ClinicPermission::PaymentCollect, true, $this->f->owner);
    $access->assign($membership, [$role->id], $this->f->owner);
    $look($login)->assertForbidden();

    $access->setPermission($role, ClinicPermission::DayClosingPerform, true, $this->f->owner);
    // Closing carries seeing with it.
    $look($login)->assertOk();
    $close($login)->assertCreated();
});

test('a new accountant role reads the closings and can neither close nor review one', function () use ($close, $look) {
    $login = employedAs($this->f, ClinicRole::Doctor, 'Books');
    Models\ClinicEmployee::query()->where('user_id', $login[0]->id)->update(['status' => 'active']);
    setPermissionsTeamId($this->f->branch->id);
    $login[0]->syncRoles([]);
    $membership = Models\ClinicMembership::query()->withoutGlobalScopes()->findOrFail($login[1][ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID]);
    $access = app(ClinicCustomAccess::class);
    $access->assign($membership, [$access->create($this->f->clinic, 'Accounts', 'Accountant', $this->f->owner)->id], $this->f->owner);

    $close(employedAs($this->f, ClinicRole::Receptionist, 'Desk'))->assertCreated();
    $row = Models\DailyCashClosing::query()->withoutGlobalScopes()->sole();

    $look($login)->assertOk()->assertJsonPath('can.perform', false)->assertJsonPath('review', null);
    $close($login)->assertForbidden();
    asLogin($login)->postJson("/clinic/reception/day-closing/{$row->id}/reopen", ['reason' => 'x'])->assertForbidden();
});

test('a closing is reviewed, corrected, reopened and closed again, each step recorded', function () use ($close, $look) {
    $desk = employedAs($this->f, ClinicRole::Receptionist, 'Desk');
    $reviewer = employedAs($this->f, ClinicRole::BillingStaff, 'Reviewer');
    grantRole($this->f, ClinicRole::BillingStaff, ClinicPermission::DayClosingApprove);
    $close($desk, ['counted_cash' => 100, 'notes' => 'Float left in'])->assertCreated();
    $row = Models\DailyCashClosing::query()->withoutGlobalScopes()->sole();
    $url = "/clinic/reception/day-closing/{$row->id}";

    asLogin($desk)->postJson("{$url}/approve")->assertForbidden();
    asLogin($reviewer)->postJson("{$url}/approve")->assertOk()->assertJsonPath('summary.closing.status', 'approved')->assertJsonPath('summary.closing.reviewed_by', 'Reviewer');

    // A correction needs a reason, keeps the old figures in the audit and needs approving again.
    asLogin($reviewer)->patchJson($url, ['counted_cash' => 80])->assertStatus(422);
    asLogin($reviewer)->patchJson($url, ['counted_cash' => 80, 'notes' => 'Recounted', 'reason' => 'Miscounted'])
        ->assertOk()->assertJsonPath('summary.closing.status', 'closed')->assertJsonPath('summary.closing.difference', 80);

    asLogin($reviewer)->postJson("{$url}/reopen", ['reason' => 'A payment was missing'])->assertOk()->assertJsonPath('summary.closing.status', 'reopened');
    asLogin($reviewer)->postJson("{$url}/approve")->assertStatus(422);
    $close($desk, ['counted_cash' => 0])->assertCreated();

    expect(Models\DailyCashClosing::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(array_column($look($desk)->json('history'), 'event'))->toBe(['Closed', 'Approved', 'Corrected', 'Reopened', 'Closed again']);
    $corrected = Models\SecurityAuditLog::query()->where('event', 'billing.day_corrected')->sole();
    expect($corrected->context['before']['counted_cash'])->toEqual(100)
        ->and($corrected->context['after']['counted_cash'])->toEqual(80)
        ->and($corrected->context['reason'])->toBe('Miscounted')
        ->and($corrected->actor_user_id)->toBe($reviewer[0]->id);
});

test('nobody but the owner approves a day they closed themselves', function () use ($close) {
    $desk = employedAs($this->f, ClinicRole::Receptionist, 'Desk');
    grantRole($this->f, ClinicRole::Receptionist, ClinicPermission::DayClosingApprove);
    $close($desk)->assertCreated();
    $row = Models\DailyCashClosing::query()->withoutGlobalScopes()->sole();

    // The button is not offered to them, and the server refuses it anyway.
    asLogin($desk)->getJson('/clinic/reception/day-closing?date=2026-10-15')->assertJsonPath('review.approve', null);
    asLogin($desk)->postJson("/clinic/reception/day-closing/{$row->id}/approve")->assertStatus(422)->assertJsonPath('message', 'Someone else must approve a day you closed yourself.');
    asLogin($this->owner)->postJson("/clinic/reception/day-closing/{$row->id}/approve")->assertOk();
});

test('a Clinic Admin confirms their password before reviewing', function () use ($close) {
    $admin = employedAs($this->f, ClinicRole::ClinicAdmin, 'Admin');
    grantRole($this->f, ClinicRole::ClinicAdmin, ClinicPermission::DayClosingApprove);
    $close(employedAs($this->f, ClinicRole::Receptionist, 'Desk'))->assertCreated();
    $row = Models\DailyCashClosing::query()->withoutGlobalScopes()->sole();

    asLogin($admin)->postJson("/clinic/reception/day-closing/{$row->id}/approve")->assertForbidden();
    $this->post('/clinic/owner-mode', ['password' => 'password'])->assertSessionHasNoErrors();
    $this->postJson("/clinic/reception/day-closing/{$row->id}/approve")->assertOk();
});

test('a doctor-owner closes the day in Owner Mode, not in Doctor Mode', function () use ($close, $look) {
    $this->f->doctor('Dr. Owner', $this->f->owner);

    $look($this->owner)->assertForbidden()->assertHeader('X-Owner-Mode-Required', 'inactive');
    $close($this->owner)->assertForbidden();
    asLogin($this->owner)->post('/clinic/owner-mode', ['password' => 'password']);
    $this->postJson('/clinic/reception/day-closing', ['date' => '2026-10-15', 'counted_cash' => 0])->assertCreated();
});

test('a closing belongs to its branch', function () use ($close) {
    $second = Models\Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Second', 'status' => BranchStatus::Active]);
    $desk = employedAs($this->f, ClinicRole::Receptionist, 'Desk');
    grantRole($this->f, ClinicRole::Receptionist, ClinicPermission::DayClosingApprove);
    $close($desk)->assertCreated();
    $row = Models\DailyCashClosing::query()->withoutGlobalScopes()->sole();

    // The owner working at the other branch sees that branch's day, and cannot reach this one's closing.
    $elsewhere = [$this->f->owner, [ClinicContext::SESSION_BRANCH_ID => $second->id] + $this->f->session];
    asLogin($elsewhere)->getJson('/clinic/reception/day-closing?date=2026-10-15')->assertOk()->assertJsonPath('closing', null);
    asLogin($elsewhere)->postJson("/clinic/reception/day-closing/{$row->id}/approve")->assertNotFound();
    asLogin($elsewhere)->postJson("/clinic/reception/day-closing/{$row->id}/reopen", ['reason' => 'x'])->assertNotFound();

    // Staff whose role is held at this branch only are refused at the other.
    $atSecond = [$desk[0], [ClinicContext::SESSION_BRANCH_ID => $second->id] + $desk[1]];
    asLogin($atSecond)->getJson('/clinic/reception/day-closing?date=2026-10-15')->assertForbidden();
});

test('financial reports granted alone open the money reports', function () {
    $desk = employedAs($this->f, ClinicRole::Receptionist, 'Desk');
    asLogin($desk)->get('/clinic/reports')->assertForbidden();

    grantRole($this->f, ClinicRole::Receptionist, ClinicPermission::FinancialReports);
    $reports = asLogin($desk)->get('/clinic/reports')->assertOk()->viewData('page')['props'];
    expect(json_encode($reports))->toContain('finance_revenue')->not->toContain('clinical_consultations');
});

test('the upgrade keeps closing for whoever could close before, and gives it to nobody else', function () {
    $access = app(ClinicCustomAccess::class);
    $role = function (string $name, array $permissions) use ($access) {
        $made = $access->create($this->f->clinic, $name, null, $this->f->owner);
        foreach ($permissions as $permission) {
            $access->setPermission($made, ClinicPermission::from($permission), true, $this->f->owner);
        }

        return $made;
    };
    $desk = $role('Old desk', ['payment.collect', 'front_office.operate', 'queue.manage']);
    $cashier = $role('Cashier', ['payment.collect', 'billing.view']);
    $books = $role('Books', ['billing.view', 'collections.view', 'reports.financial']);
    foreach (['billing.view', 'collections.view', 'reports.financial'] as $permission) {
        grantRole($this->f, ClinicRole::ClinicAdmin, ClinicPermission::from($permission));
    }
    grantRole($this->f, ClinicRole::Receptionist, ClinicPermission::PaymentCollect, false);
    $holds = fn (ClinicRole $standard) => Role::query()->where('name', $standard->value)->whereNull('branch_id')->sole()->hasPermissionTo('day_closing.perform');
    // As the database stood before the upgrade.
    DB::table('spatie_role_has_permissions')->whereIn('permission_id', Permission::query()->where('name', 'like', 'day_closing.%')->pluck('id'))->delete();

    $migration = require database_path('migrations/2026_12_17_130100_add_day_closing_permissions.php');
    $migration->up();
    $migration->up();

    $custom = fn (int $id) => DB::table('clinic_custom_role_permissions')->where('clinic_custom_role_id', $id)->where('permission', 'like', 'day_closing.%')->orderBy('permission')->pluck('permission')->all();
    expect($custom($desk->id))->toBe(['day_closing.perform', 'day_closing.view'])
        ->and($custom($cashier->id))->toBe([])
        // Whoever read the closings in the money reports still sees them, and does not gain closing.
        ->and($custom($books->id))->toBe(['day_closing.view'])
        ->and(DB::table('clinic_role_permission_overrides')->where('role_name', ClinicRole::ClinicAdmin->value)->where('permission', 'like', 'day_closing.%')->pluck('permission')->all())->toBe(['day_closing.view'])
        ->and($holds(ClinicRole::Receptionist))->toBeTrue()
        ->and($holds(ClinicRole::BillingStaff))->toBeFalse()
        ->and($holds(ClinicRole::ClinicAdmin))->toBeFalse()
        // This clinic had taken payments from its desk, so its desk could not close and still cannot.
        ->and(DB::table('clinic_role_permission_overrides')->where('role_name', 'Receptionist')->where('permission', 'like', 'day_closing.%')->pluck('granted')->map(fn ($value) => (bool) $value)->all())->toBe([false, false]);
});
