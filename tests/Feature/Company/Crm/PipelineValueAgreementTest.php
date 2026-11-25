<?php

use App\LeadStatus;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use App\Services\CrmMetricsService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * "Open pipeline" is one number wherever it is shown.
 *
 * The overview used to total every deal's MRR and every deal's ARR separately
 * and only then pick one — so as soon as a single deal carried an ARR, every
 * deal that carried only an MRR dropped out of the total. The Deals page values
 * each deal on its own, and the two pages disagreed by tens of lakhs.
 */
it('values each open deal on its own, so an MRR-only deal is not dropped by an ARR deal', function () {
    setPermissionsTeamId(0);
    $org = Organization::factory()->create();
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => $org->id]);

    Lead::factory()->create(['organization_id' => $org->id, 'status' => LeadStatus::New, 'expected_arr' => 120000, 'expected_mrr' => 0, 'probability_to_close' => 50]);
    Lead::factory()->create(['organization_id' => $org->id, 'status' => LeadStatus::Contacted, 'expected_arr' => 0, 'expected_mrr' => 10000, 'probability_to_close' => 50]);

    $kpis = app(CrmMetricsService::class)->kpis($admin);

    expect($kpis['active_pipeline_value'])->toBe(240000.0)
        ->and($kpis['weighted_pipeline_value'])->toBe(120000.0);
});
