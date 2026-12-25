<?php

declare(strict_types=1);

use App\LeadStatus;
use App\Models\Lead;
use App\Models\User;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * A figure on the CEO dashboard must open the records it counts. The three sales tiles once all opened the Deals page's
 * default queue (new and contacted deals only), so "Deals won: 2" led to a list with no won deal in it. Each tile now opens
 * the Deals page with exactly its own filters; this proves the list's total equals the tile's number.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
});

/** A deal with the given status, created and (for the stage) entered on the given day. */
function drillDeal(LeadStatus $status, string $createdOn = 'now', ?string $enteredOn = null): Lead
{
    $lead = Lead::factory()->create(['status' => $status]);
    $lead->forceFill([
        'created_at' => now()->modify($createdOn),
        'updated_at' => now()->modify($enteredOn ?? $createdOn),
        'stage_entered_at' => now()->modify($enteredOn ?? $createdOn),
    ])->saveQuietly();

    return $lead;
}

/** The number a tile shows and the number of records the page it opens lists. */
function drillFigures(User $admin): array
{
    $dashboard = test()->actingAs($admin)->get(route('company.dashboard'))->assertOk()->original->getData()['page']['props']['dashboard'];

    $listed = fn (array $query) => test()->actingAs($admin)->get(route('company.crm.deals.index', $query))
        ->assertOk()->original->getData()['page']['props']['deals']['meta']['total'];

    $openStages = 'new,contacted,demo_scheduled,demo_completed,trial_active,negotiation,quotation_sent,quotation_approved,payment_received';
    $pipelineKpi = collect($dashboard['kpis'])->firstWhere('key', 'pipeline');

    return [
        'new_leads' => [$dashboard['sales']['new_leads'], $listed(['queue' => 'all', 'created_from' => $dashboard['period']['from'], 'created_to' => $dashboard['period']['to']])],
        'won' => [$dashboard['sales']['won'], $listed(['queue' => 'all', 'stage' => 'won', 'stage_entered_from' => $dashboard['period']['from'], 'stage_entered_to' => $dashboard['period']['to']])],
        'open' => [(int) preg_replace('/\D.*/', '', $pipelineKpi['caption']), $listed(['queue' => 'all', 'stage' => $openStages])],
    ];
}

it('lists exactly the deals each sales tile counts', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);

    /* This month: three open deals, one won, one lost. Earlier: one won and one open that must not be counted as new or won now. */
    drillDeal(LeadStatus::New);
    drillDeal(LeadStatus::Contacted);
    drillDeal(LeadStatus::DemoScheduled);
    drillDeal(LeadStatus::Won);
    drillDeal(LeadStatus::Lost);
    drillDeal(LeadStatus::Won, '-70 days');
    drillDeal(LeadStatus::TrialActive, '-70 days');

    $figures = drillFigures($admin);

    expect($figures['new_leads'])->toBe([5, 5])
        ->and($figures['won'])->toBe([1, 1])
        ->and($figures['open'])->toBe([4, 4]);
});

it('ignores a stage-entered window that is only half given', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    drillDeal(LeadStatus::Won);
    drillDeal(LeadStatus::Won, '-70 days');

    $total = $this->actingAs($admin)
        ->get(route('company.crm.deals.index', ['queue' => 'all', 'stage' => 'won', 'stage_entered_from' => now()->startOfMonth()->toDateString()]))
        ->assertOk()->original->getData()['page']['props']['deals']['meta']['total'];

    expect($total)->toBe(2);
});
