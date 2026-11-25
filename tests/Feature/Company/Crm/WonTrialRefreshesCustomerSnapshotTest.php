<?php

use App\LeadStatus;
use App\Models\CompanyPlan;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Task;
use App\Models\Trial;
use App\Models\User;
use App\Observers\CRM\TrialObserver;
use App\Services\CustomerProvisioningEngine;
use App\Services\CustomerSuccess\AccountSnapshotService;
use App\TaskPriority;
use App\TaskStatus;
use App\TaskType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Winning a deal whose trial already built the customer takes the
 * existing-organisation branch of the engine. That branch writes the contract
 * and used to return without rebuilding the Customers snapshot, so Accounts
 * showed the new customer as "Not Provisioned" with no contract.
 */
it('rebuilds the customer snapshot when a trial customer is won', function () {
    $organization = Organization::factory()->create();
    $rep = User::factory()->masterAdmin()->create(['organization_id' => $organization->id]);
    $plan = CompanyPlan::factory()->create(['key' => 'growth', 'name' => 'Growth', 'trial_duration_days' => 14]);

    $lead = Lead::factory()->create([
        'organization_id' => $organization->id,
        'email' => 'won@snapshot.test',
        'phone' => '919600000002',
        'status' => LeadStatus::DemoCompleted->value,
        'assigned_user_id' => $rep->id,
    ]);

    $this->actingAs($rep)
        ->post(route('company.crm.leads.create-trial', $lead), ['company_plan_id' => $plan->id])
        ->assertSessionHasNoErrors();

    $trial = Trial::where('lead_id', $lead->id)->firstOrFail();
    expect($trial->isProvisioned())->toBeTrue();

    $spy = $this->spy(AccountSnapshotService::class);

    app(CustomerProvisioningEngine::class)->provision($lead->fresh());

    $spy->shouldHaveReceived('refreshIfCustomer')->atLeast()->once();
});

it('closes the demo and trial reminders when the trial customer is won, and nothing else', function () {
    $organization = Organization::factory()->create();
    $rep = User::factory()->masterAdmin()->create(['organization_id' => $organization->id]);
    $plan = CompanyPlan::factory()->create(['key' => 'growth', 'name' => 'Growth', 'trial_duration_days' => 14]);

    $lead = Lead::factory()->create([
        'organization_id' => $organization->id,
        'email' => 'tasks@snapshot.test',
        'phone' => '919600000003',
        'status' => LeadStatus::DemoCompleted->value,
        'assigned_user_id' => $rep->id,
    ]);

    $this->actingAs($rep)
        ->post(route('company.crm.leads.create-trial', $lead), ['company_plan_id' => $plan->id])
        ->assertSessionHasNoErrors();

    $customer = Organization::findOrFail($lead->fresh()->customer_organization_id);

    $morph = $customer->getMorphClass();

    $demoTask = Task::create([
        'title' => 'Demo Scheduled: Tasks Clinic',
        'type' => TaskType::Demo,
        'status' => TaskStatus::Pending,
        'priority' => TaskPriority::High,
        'due_at' => now()->addDay(),
        'taskable_type' => $morph,
        'taskable_id' => $customer->id,
    ]);

    $otherTask = Task::create([
        'title' => 'Schedule the first review call',
        'type' => TaskType::FollowUp,
        'status' => TaskStatus::Pending,
        'priority' => TaskPriority::Medium,
        'due_at' => now()->addWeek(),
        'taskable_type' => $morph,
        'taskable_id' => $customer->id,
    ]);

    $endingSoon = Task::query()
        ->where('taskable_type', $morph)
        ->where('taskable_id', $customer->id)
        ->where('title', TrialObserver::ENDING_SOON_TASK_TITLE)
        ->firstOrFail();

    app(CustomerProvisioningEngine::class)->provision($lead->fresh());

    expect($demoTask->fresh()->status)->toBe(TaskStatus::Cancelled)
        ->and($endingSoon->fresh()->status)->toBe(TaskStatus::Cancelled)
        ->and($otherTask->fresh()->status)->toBe(TaskStatus::Pending);
});
