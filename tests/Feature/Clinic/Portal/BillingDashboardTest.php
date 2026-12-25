<?php

use App\ClinicPermission;
use App\ClinicRole;
use App\Models\ClinicEmployee;
use App\Models\DailyCashClosing;
use App\Services\BillingService;
use App\Services\Staff\ClinicRolePermissions;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\ReceptionFixture;

/*
 * The billing desk's Dashboard: its own operational cards built from the ledger it already reads, never the owner's money
 * (profit, expenses, salaries, the target), and day closing only where the owner has given it, always for the owner to review.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $this->withoutMiddleware(ThrottleRequests::class);
    setPermissionsTeamId(null);
    foreach (ClinicPermission::cases() as $permission) {
        Permission::firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
    }
    foreach (ClinicRole::cases() as $role) {
        Role::firstOrCreate(['name' => $role->value, 'guard_name' => 'web', 'branch_id' => null])->syncPermissions($role->permissions());
    }
    $this->f = ReceptionFixture::make('billing-dashboard');
    $this->patient = $this->f->patient('Ravi', 'Kumar');

    $this->employed = function (ClinicRole $role, string $name): array {
        $login = $this->f->memberWithRole($role);
        ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $login[0]->id, 'name' => $name, 'email' => $login[0]->email, 'status' => 'active']);

        return $login;
    };
    $this->as = function (array $login) {
        app()->forgetScopedInstances();
        foreach (app('router')->getRoutes() as $route) {
            $route->flushController();
        }
        app('auth')->forgetGuards();
        ClinicRolePermissions::flush();
        $this->flushSession();

        return $this->actingAs($login[0]->fresh())->withSession($login[1]);
    };
    /** The Dashboard as the browser ends up with it: the first response, then the widgets that follow. */
    $this->open = function (array $login): array {
        $result = [];
        ($this->as)($login)->get('/clinic/dashboard')->assertOk()->assertInertia(function (Assert $page) use (&$result) {
            $first = $page->toArray();
            $result = $first['props'];
            $page->loadDeferredProps(function (Assert $reload) use (&$result) {
                $result['widgets'] = $reload->toArray()['props']['widgets'];
            });
        });
        $result['ids'] = [...array_keys($result['actions']), ...array_keys($result['widgets'])];

        return $result;
    };
    /** The member switches on every card their access allows. */
    $this->showEverything = function (array $login): array {
        $layout = ($this->open)($login)['layout'];
        ($this->as)($login)->put('/clinic/preferences/dashboard', ['order' => array_column($layout, 'id'), 'hidden' => []])->assertSessionHasNoErrors();

        return ($this->open)($login);
    };
    $this->bill = fn (float $amount, ?ClinicEmployee $by = null) => app(BillingService::class)->createBill(
        $this->f->clinic, $this->patient, $this->f->branch, [['description' => 'Filling', 'quantity' => 1, 'unit_price' => $amount]], creator: $by,
    );
    $this->pay = fn ($bill, float $amount, ?ClinicEmployee $by, string $status = 'successful') => DB::table('patient_billing_payments')->insert([
        'patient_billing_id' => $bill->id, 'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'payment_method' => 'cash',
        'amount' => $amount, 'status' => $status, 'paid_at' => now(), 'recorded_by' => $by?->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
});

test('billing staff get alerts and their own billing day, built from the ledger', function () {
    $login = ($this->employed)(ClinicRole::BillingStaff, 'Biller');
    $me = ClinicEmployee::query()->where('user_id', $login[0]->id)->sole();

    $mine = ($this->bill)(1200, $me);
    ($this->pay)($mine, 500, $me);
    DB::table('patient_billings')->where('id', $mine->id)->update(['status' => 'partially_paid', 'outstanding_balance' => 700]);
    ($this->bill)(300, null);
    $old = ($this->bill)(900, null);
    DB::table('patient_billings')->where('id', $old->id)->update(['issued_at' => now()->subDays(10)]);
    ($this->pay)($old, 50, null, 'failed');

    $props = ($this->open)($login);
    $alerts = collect($props['widgets']['billing_alerts']['rows'])->keyBy('id');
    $own = collect($props['widgets']['my_billing_today']['items'])->keyBy('key');

    expect($props['ids'])->toContain('billing_alerts', 'my_billing_today', 'outstanding', 'pending_invoices', 'recent_transactions', 'receive_payment')
        ->and($alerts['unpaid_week'])->toMatchArray(['badge' => '1', 'value' => 900.0])
        ->and($alerts['part_paid'])->toMatchArray(['badge' => '1', 'value' => 700.0])
        ->and($alerts['payments_not_completed']['badge'])->toBe('1')
        // Their own day only: the other bills and the other desk's payments are not theirs.
        ->and($own['bills_by_me'])->toMatchArray(['value' => 1200.0, 'note' => '1 bill'])
        ->and($own['payments_by_me'])->toMatchArray(['value' => 500.0, 'note' => '1 payment'])
        ->and($own['due_on_mine'])->toMatchArray(['value' => 700.0, 'note' => '1 open']);
});

test('the billing desk cards are for the billing desk, not the front desk, the owner or an administrator', function () {
    foreach ([[$this->f->owner, $this->f->session], $this->f->memberWithRole(ClinicRole::Receptionist), $this->f->memberWithRole(ClinicRole::ClinicAdmin)] as $login) {
        expect(($this->open)($login)['ids'])->not->toContain('billing_alerts', 'my_billing_today');
    }
});

test('billing staff are given no profit, expenses, salaries or owner analytics, however the dashboard is arranged', function () {
    $login = ($this->employed)(ClinicRole::BillingStaff, 'Biller');
    ($this->bill)(1000, null);
    // The owner has set a monthly goal; it is theirs.
    $this->f->clinic->update(['dashboard_config' => ['monthly_target' => 90000]]);

    $props = ($this->showEverything)($login);
    $json = json_encode($props['widgets']);

    expect($props['ids'])->not->toContain(
        'financial_summary', 'expense_categories', 'financial_tasks', 'payroll_stats', 'salaries', 'add_expense', 'expenses', 'payroll',
        'reconciliation', 'day_closing', 'approvals', 'setup_steps', 'team_stats', 'numbers', 'financial_summary_page',
    )
        // What is drawn carries only the ledger: no spending or profit series or figures, no target.
        ->and(collect($props['widgets']['revenue_chart']['series'])->pluck('key')->all())->toBe(['billed', 'collected'])
        ->and($json)->not->toContain('"month_profit"', '"expenses"', '"net"', 'salar', 'profit')
        ->and($props['widgets']['month_money']['money']['target']['target'])->toBeNull();

    // The owner still sees the goal.
    $owner = ($this->open)([$this->f->owner, $this->f->session]);
    expect($owner['widgets']['month_money']['money']['target']['target'])->toEqual(90000);
});

test('the pages behind the owner\'s money stay closed to billing staff', function () {
    $login = ($this->employed)(ClinicRole::BillingStaff, 'Biller');

    foreach (['/clinic/expenses', '/clinic/payroll', '/clinic/billing/summary', '/clinic/reception/day-closing'] as $url) {
        ($this->as)($login)->get($url)->assertForbidden();
    }
    ($this->as)($login)->postJson('/clinic/reception/day-closing', ['date' => '2026-10-15', 'counted_cash' => 0])->assertForbidden();
    ($this->as)($login)->postJson('/clinic/reception/day-closing/1/approve')->assertForbidden();
    ($this->as)($login)->get('/clinic/billing')->assertOk();
});

test('when the owner lets billing staff close the day, it goes to the owner for review and billing cannot approve it', function () {
    $login = ($this->employed)(ClinicRole::BillingStaff, 'Biller');
    expect(($this->open)($login)['ids'])->not->toContain('day_closing', 'reconciliation');

    app(ClinicRolePermissions::class)->set($this->f->clinic, ClinicRole::BillingStaff, ClinicPermission::DayClosingPerform, true, $this->f->owner);

    // Now the closing button and the closing status are theirs, and nothing else changed about their money access.
    $props = ($this->open)($login);
    expect($props['ids'])->toContain('day_closing', 'reconciliation')->not->toContain('expense_categories', 'payroll_stats', 'financial_summary');

    ($this->as)($login)->postJson('/clinic/reception/day-closing', ['date' => '2026-10-15', 'counted_cash' => 0])->assertCreated()->assertJsonPath('closing.status', 'closed');
    $closing = DailyCashClosing::query()->withoutGlobalScopes()->sole();
    ($this->as)($login)->postJson("/clinic/reception/day-closing/{$closing->id}/approve")->assertForbidden();
    ($this->as)($login)->postJson("/clinic/reception/day-closing/{$closing->id}/reopen", ['reason' => 'x'])->assertForbidden();

    // The owner sees it waiting, and approves it.
    $owner = [$this->f->owner, $this->f->session];
    $row = collect(($this->open)($owner)['widgets']['reconciliation']['rows'])->first();
    expect($row['secondary'])->toContain('waiting for approval');
    ($this->as)($owner)->postJson("/clinic/reception/day-closing/{$closing->id}/approve")->assertOk()->assertJsonPath('summary.closing.status', 'approved');
    expect(collect(($this->open)($owner)['widgets']['reconciliation']['rows'])->first()['secondary'])->not->toContain('waiting for approval');
});
