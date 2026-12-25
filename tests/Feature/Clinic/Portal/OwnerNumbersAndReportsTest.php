<?php

use App\AppointmentStatus;
use App\ClinicPermission;
use App\ClinicRole;
use App\Models\ClinicExpense;
use App\Models\ClinicMembership;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\Leave;
use App\Services\Business\ClinicExpenses;
use App\Services\ClinicContext;
use App\Services\Inventory\ClinicInventory;
use App\Services\Staff\ClinicRolePermissions;
use App\Services\Staff\LeaveWorkflow;
use App\Support\Dashboards\DashboardPreferences;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/**
 * The owner's numbers for any dates and doctor, one page of things to approve,
 * and the stock reports with their Excel and PDF files.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('numbers');
    giveAdminMoney($this->f->clinic, $this->f->owner);
    $plan = CompanyPlan::factory()->create();
    $plan->features()->sync(collect(['patients', 'appointments', 'billing', 'inventory'])
        ->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
    CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'company_plan_id' => $plan->id]);
    // The numbers card waits in Customize; here the clinic has switched it on.
    app(DashboardPreferences::class)->saveDefault($this->f->clinic, 'default', ['order' => [], 'hidden' => [], 'shown' => ['numbers'], 'wide' => [], 'period' => null], null);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
    $this->props = function ($request, string $url): array {
        $props = [];
        $request->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$props) {
            $props = $page->toArray()['props'];
        });

        return $props;
    };
    $this->figures = fn (array $numbers, string $group): array => collect(collect($numbers['groups'])->firstWhere('key', $group)['figures'])->pluck('value', 'key')->all();
});

test('the home numbers follow the dates and the doctor asked for', function () {
    $patient = $this->f->patient();
    $this->f->appointment($patient, $this->f->doctorA, CarbonImmutable::parse('2026-10-20 09:00'), AppointmentStatus::Completed);
    $this->f->appointment($patient, $this->f->doctorB, CarbonImmutable::parse('2026-10-19 09:00'), AppointmentStatus::NoShow);

    $today = ($this->props)(($this->asOwner)(), '/clinic/dashboard')['numbers'];
    expect($today['period'])->toBe('today')
        ->and(($this->figures)($today, 'visits'))->toMatchArray(['appointments' => 1, 'completed' => 1, 'missed' => 0]);

    $week = ($this->props)(($this->asOwner)(), '/clinic/dashboard?period=week')['numbers'];
    expect(($this->figures)($week, 'visits'))->toMatchArray(['appointments' => 2, 'completed' => 1, 'missed' => 1]);

    $oneDoctor = ($this->props)(($this->asOwner)(), "/clinic/dashboard?period=week&doctor={$this->f->doctorB->id}")['numbers'];
    expect($oneDoctor['doctor'])->toBe($this->f->doctorB->id)
        ->and(($this->figures)($oneDoctor, 'visits'))->toMatchArray(['appointments' => 1, 'completed' => 0, 'missed' => 1]);

    $chosen = ($this->props)(($this->asOwner)(), '/clinic/dashboard?period=custom&from=2026-10-19&to=2026-10-19')['numbers'];
    expect(($this->figures)($chosen, 'visits'))->toMatchArray(['appointments' => 1, 'missed' => 1]);
});

test('money in the home numbers goes to the owner, and to an administrator only when given it', function () {
    [$admin, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    foreach ([ClinicPermission::BillingView, ClinicPermission::CollectionsView] as $permission) {
        app(ClinicRolePermissions::class)->set($this->f->clinic, ClinicRole::ClinicAdmin, $permission, false, $this->f->owner);
    }

    $mine = ($this->props)(($this->asOwner)(), '/clinic/dashboard')['numbers'];
    $theirs = ($this->props)($this->actingAs($admin)->withSession($session), '/clinic/dashboard')['numbers'];

    expect(array_column($mine['groups'], 'key'))->toContain('money')
        ->and(array_column($theirs['groups'], 'key'))->not->toContain('money');
});

test('leave and expenses can be decided from the approvals page', function () {
    $leave = app(LeaveWorkflow::class)->request($this->f->clinic, $this->f->doctorA, ['leave_type' => array_key_first(config('clinic_staff.leave_types')), 'start_date' => '2026-10-25', 'end_date' => '2026-10-26'], $this->f->owner);
    [$admin, $adminSession] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    auth()->login($admin);
    app(ClinicContext::class)->setMembership(ClinicMembership::query()->withoutGlobalScopes()->findOrFail($adminSession[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID]));
    $category = app(ClinicExpenses::class)->categories($this->f->clinic)->first();
    app(ClinicExpenses::class)->record($this->f->clinic, ['title' => 'Chair repair', 'amount' => 900, 'spent_on' => '2026-10-20', 'category_id' => $category->id, 'branch_id' => $this->f->branch->id], $admin, null);

    $waiting = ($this->props)(($this->asOwner)(), '/clinic/approvals')['waiting'];
    expect($waiting['leaves']['total'])->toBe(1)
        ->and($waiting['expenses']['rows'][0]['title'])->toBe('Chair repair');

    ($this->asOwner)()->from('/clinic/approvals')->post($waiting['leaves']['rows'][0]['approve'], ['from_approvals' => true])
        ->assertRedirect('/clinic/approvals');
    ($this->asOwner)()->from('/clinic/approvals')->post($waiting['expenses']['rows'][0]['approve'])
        ->assertRedirect('/clinic/approvals')->assertSessionHasNoErrors();

    expect($leave->fresh()->status)->toBe(Leave::APPROVED)
        ->and(ClinicExpense::withoutGlobalScopes()->sole()->status)->toBe(ClinicExpense::APPROVED);
});

test('stock reports show what is held, used and bought, and download as Excel and PDF', function () {
    $stock = app(ClinicInventory::class);
    $item = $stock->createItem($this->f->clinic, $this->f->owner, ['name' => 'Composite A2', 'category' => 'dental_materials', 'unit' => 'syringe', 'minimum_stock' => 2]);
    $stock->receive($this->f->clinic, $this->f->branch, $this->f->owner, $item, 10, ['unit_cost' => 100, 'vendor_name' => 'Dental Depot']);
    $stock->consume($this->f->clinic, $this->f->branch, $this->f->owner, $item, 4);

    $held = ($this->props)(($this->asOwner)(), '/clinic/reports?report=stock_on_hand')['result'];
    expect($held['rows'][0])->toMatchArray(['item' => 'Composite A2', 'on_hand' => 6, 'value' => 600]);

    $used = ($this->props)(($this->asOwner)(), '/clinic/reports?report=stock_used')['result'];
    expect($used['rows'][0])->toMatchArray(['item' => 'Composite A2', 'what' => 'Used', 'quantity' => 4, 'value' => 400]);

    $bought = ($this->props)(($this->asOwner)(), '/clinic/reports?report=stock_bought')['result'];
    expect($bought['rows'][0])->toMatchArray(['supplier' => 'Dental Depot', 'quantity' => 10, 'value' => 1000]);

    $excel = ($this->asOwner)()->get('/clinic/reports/file?report=stock_on_hand&format=excel')->assertOk()->assertDownload('stock-in-hand-2026-10-20.csv');
    expect($excel->streamedContent())->toContain('Composite A2');

    ($this->asOwner)()->get('/clinic/reports/file?report=stock_on_hand&format=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('a report file is refused to someone who may not open the report', function () {
    [$desk, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);

    $this->actingAs($desk)->withSession($session)->get('/clinic/reports/file?report=finance_revenue&format=excel')->assertNotFound();
});
