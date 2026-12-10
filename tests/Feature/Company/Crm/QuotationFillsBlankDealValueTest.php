<?php

use App\Models\CompanyPlan;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A deal is worth its package: nobody types the figure. Choosing the package
 * values the deal at once, and a quotation refines it with what it was priced for.
 *
 * Prices include GST and the deal is worth what is left without it, so ₹11,800 a
 * month is ₹10,000 of ours.
 */
beforeEach(function () {
    $this->org = Organization::factory()->create();
    $this->admin = User::factory()->masterAdmin()->create(['organization_id' => $this->org->id]);
    $this->plan = CompanyPlan::factory()->create(['price' => 11800, 'billing_period' => 'monthly']);
});

it('values a deal at its package as soon as the package is chosen', function () {
    $lead = Lead::factory()->create([
        'organization_id' => $this->org->id,
        'expected_mrr' => null,
        'expected_arr' => null,
        'selected_plan_id' => $this->plan->id,
    ]);

    // 10,000 a month is 1,20,000 a year.
    expect((float) $lead->fresh()->expected_arr)->toBe(120000.0)
        ->and((float) $lead->fresh()->expected_mrr)->toBe(10000.0);
});

it('values a yearly package at its yearly price, not twelve times it', function () {
    $yearly = CompanyPlan::factory()->create(['price' => 113280, 'billing_period' => 'yearly']);
    $lead = Lead::factory()->create(['organization_id' => $this->org->id, 'selected_plan_id' => $yearly->id]);

    expect((float) $lead->fresh()->expected_arr)->toBe(96000.0)
        ->and((float) $lead->fresh()->expected_mrr)->toBe(8000.0);
});

it('refines the deal value with the quotation raised for the package', function () {
    $lead = Lead::factory()->create(['organization_id' => $this->org->id, 'selected_plan_id' => $this->plan->id]);

    $this->actingAs($this->admin)
        ->post(route('company.crm.leads.create-quotation', $lead), ['company_plan_id' => $this->plan->id])
        ->assertSessionHasNoErrors();

    // GST is passed on, not earned: a year is 1,20,000 of ours, not the 1,41,600 paid.
    expect((float) $lead->fresh()->expected_arr)->toBe(120000.0);
});

it('ignores a value typed into the deal, because the package decides it', function () {
    $lead = Lead::factory()->create(['organization_id' => $this->org->id, 'selected_plan_id' => $this->plan->id]);

    $this->actingAs($this->admin)->put(route('company.crm.leads.update', $lead), [
        'company_name' => $lead->company_name,
        'expected_arr' => 9999999,
        'expected_mrr' => 1,
    ])->assertSessionHasNoErrors();

    expect((float) $lead->fresh()->expected_arr)->toBe(120000.0);
});

it('refuses a quotation with no package, a typed amount or a custom line', function () {
    $lead = Lead::factory()->create(['organization_id' => $this->org->id]);

    $this->actingAs($this->admin)
        ->post(route('company.crm.leads.create-quotation', $lead), [
            'amount' => 10000,
            'items' => [['title' => 'Custom', 'quantity' => 1, 'unit_price' => 10000]],
        ])
        ->assertSessionHasErrors('company_plan_id');

    expect($lead->quotations()->count())->toBe(0);

    // With a package, a typed amount does not change what it costs.
    $this->actingAs($this->admin)
        ->post(route('company.crm.leads.create-quotation', $lead), ['company_plan_id' => $this->plan->id, 'amount' => 1, 'items' => [['title' => 'x', 'quantity' => 1, 'unit_price' => 1]]])
        ->assertSessionHasNoErrors();

    /* Three months of the package. */
    expect((float) $lead->quotations()->first()->grand_total)->toBe(35400.0);
});

it('makes the quoted package the deal package when none was chosen yet', function () {
    $lead = Lead::factory()->create(['organization_id' => $this->org->id, 'selected_plan_id' => null]);

    $this->actingAs($this->admin)
        ->post(route('company.crm.leads.create-quotation', $lead), ['company_plan_id' => $this->plan->id])
        ->assertSessionHasNoErrors();

    expect($lead->fresh()->selected_plan_id)->toBe($this->plan->id)
        ->and((float) $lead->fresh()->expected_arr)->toBe(120000.0);
});
