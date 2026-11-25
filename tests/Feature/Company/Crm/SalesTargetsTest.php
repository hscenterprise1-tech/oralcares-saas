<?php

use App\LeadStatus;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\SalesTarget;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->manager = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id,
    ]), ['view-crm', 'view-leads', 'view-all-leads', 'manage-sales-targets', 'edit own leads']);
    $this->rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id,
    ]), ['view-crm', 'view-leads', 'edit own leads']);
    $this->month = now()->startOfMonth();
});

function setTarget($test, User $as, array $data = [])
{
    return $test->actingAs($as)->post(route('company.crm.targets.store'), array_merge([
        'user_id' => $test->rep->id,
        'month' => $test->month->format('Y-m'),
        'target_deals' => 4,
        'target_revenue' => 400000,
    ], $data));
}

it('lets a manager set a rep target and records it', function () {
    setTarget($this, $this->manager)->assertSessionHas('success');

    $this->assertDatabaseHas('sales_targets', ['user_id' => $this->rep->id, 'target_deals' => 4]);
    $this->assertDatabaseHas('security_audit_logs', ['event' => 'crm.sales_target_set']);
});

it('updates the same rep and month instead of adding a second target', function () {
    setTarget($this, $this->manager);
    setTarget($this, $this->manager, ['target_deals' => 9])->assertSessionHasNoErrors()->assertSessionHas('success');

    expect(SalesTarget::count())->toBe(1)->and(SalesTarget::first()->target_deals)->toBe(9);
});

it('keeps a rep from setting targets', function () {
    setTarget($this, $this->rep)->assertForbidden();

    expect(SalesTarget::count())->toBe(0);
});

it('refuses a rep from another organisation', function () {
    $stranger = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => Organization::factory()->provider()->create()->id]);

    setTarget($this, $this->manager, ['user_id' => $stranger->id])->assertNotFound();
});

it('rejects a malformed month and a negative amount', function () {
    setTarget($this, $this->manager, ['month' => '2026-13'])->assertSessionHasErrors('month');
    setTarget($this, $this->manager, ['target_revenue' => -5])->assertSessionHasErrors('target_revenue');
});

it('counts only deals won inside the month and adds the weighted pipeline to the forecast', function () {
    setTarget($this, $this->manager);

    Lead::factory()->create([
        'organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id, 'status' => LeadStatus::Won,
        'stage_entered_at' => $this->month->copy()->addDays(3), 'expected_arr' => 100000,
    ]);
    Lead::factory()->create([
        'organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id, 'status' => LeadStatus::Won,
        'stage_entered_at' => $this->month->copy()->subDays(5), 'expected_arr' => 999999,
    ]);
    Lead::factory()->create([
        'organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id, 'status' => LeadStatus::Negotiation,
        'expected_arr' => 200000, 'probability_to_close' => 50,
    ]);

    $this->actingAs($this->manager)->get(route('company.crm.targets.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.won_deals', 1)
            ->where('rows.0.won_revenue', 100000)
            ->where('rows.0.weighted_pipeline', 100000)
            ->where('rows.0.forecast_revenue', 200000)
            ->where('rows.0.revenue_percent', 25)
            ->where('rows.0.on_track', false)
            ->where('canSet', true));
});

it('shows a rep only their own row and no way to set targets', function () {
    setTarget($this, $this->manager);
    SalesTarget::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->manager->id, 'period_month' => $this->month->toDateString()]);

    $this->actingAs($this->rep)->get(route('company.crm.targets.index'))
        ->assertInertia(fn ($page) => $page->has('rows', 1)->where('rows.0.user_id', $this->rep->id)->where('canSet', false));
});

it('falls back to the current month for a bad month in the address', function () {
    $this->actingAs($this->manager)->get(route('company.crm.targets.index', ['month' => 'nonsense']))
        ->assertInertia(fn ($page) => $page->where('month', now()->format('Y-m')));
});

it('lets a master admin, who belongs to no organisation, set and see targets in the provider organisation', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => null]);

    setTarget($this, $admin)->assertSessionHas('success');

    $this->assertDatabaseHas('sales_targets', ['organization_id' => $this->org->id, 'user_id' => $this->rep->id]);
    $this->actingAs($admin)->get(route('company.crm.targets.index'))
        ->assertInertia(fn ($page) => $page->has('rows', 1)->where('canSet', true)->has('reps'));
});
