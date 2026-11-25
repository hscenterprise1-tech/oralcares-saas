<?php

use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A deal at Closing with a quotation in hand used to count as ₹0 in the
 * pipeline. The quotation now fills a blank expected value — and only a blank.
 */
beforeEach(function () {
    $this->org = Organization::factory()->create();
    $this->admin = User::factory()->masterAdmin()->create(['organization_id' => $this->org->id]);
});

it('fills a blank expected value from the quotation', function () {
    $lead = Lead::factory()->create([
        'organization_id' => $this->org->id,
        'expected_mrr' => null,
        'expected_arr' => null,
    ]);

    $this->actingAs($this->admin)
        ->post(route('company.crm.leads.create-quotation', $lead), ['amount' => 10000])
        ->assertSessionHasNoErrors();

    $lead->refresh();

    // 18% GST on 10000 monthly = 11800; annualised = 141600; monthly equivalent = 11800.
    expect((float) $lead->expected_arr)->toBe(141600.0)
        ->and((float) $lead->expected_mrr)->toBe(11800.0);
});

it('never overwrites a value the rep entered', function () {
    $lead = Lead::factory()->create([
        'organization_id' => $this->org->id,
        'expected_mrr' => 5000,
        'expected_arr' => null,
    ]);

    $this->actingAs($this->admin)
        ->post(route('company.crm.leads.create-quotation', $lead), ['amount' => 10000])
        ->assertSessionHasNoErrors();

    $lead->refresh();

    expect((float) $lead->expected_mrr)->toBe(5000.0)
        ->and($lead->expected_arr)->toBeNull();
});
