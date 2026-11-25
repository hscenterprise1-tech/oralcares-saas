<?php

use App\LeadStatus;
use App\Models\CompanyPlan;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Trial;
use App\Models\User;
use App\TrialStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Finishing a demo as "wants a trial" writes a plan-less trial row first and
 * opens the Start-trial form second. The form has to win.
 */
beforeEach(function () {
    $this->organization = Organization::factory()->create();

    $this->rep = User::factory()->masterAdmin()->create([
        'organization_id' => $this->organization->id,
    ]);

    $this->plan = CompanyPlan::factory()->create([
        'key' => 'growth',
        'name' => 'Growth',
        'max_doctors' => 5,
        'trial_duration_days' => 14,
    ]);
});

function dealAfterDemo(object $test, array $overrides = []): Lead
{
    return Lead::factory()->create(array_merge([
        'organization_id' => $test->organization->id,
        'company_name' => 'Chosen Plan Dental',
        'email' => 'owner@chosenplan.test',
        'phone' => '919600000001',
        'status' => LeadStatus::DemoCompleted->value,
        'assigned_user_id' => $test->rep->id,
    ], $overrides));
}

function planlessTrialFor(Lead $lead): Trial
{
    return Trial::factory()->create([
        'lead_id' => $lead->id,
        'company_plan_id' => null,
        'plan' => 'Basic Trial Plan',
        'status' => TrialStatus::Active,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(14)->toDateString(),
    ]);
}

it('applies the package chosen in the form to the trial the demo already created', function () {
    $lead = dealAfterDemo($this);
    $existing = planlessTrialFor($lead);

    $this->actingAs($this->rep)
        ->post(route('company.crm.leads.create-trial', $lead), [
            'company_plan_id' => $this->plan->id,
            'duration_days' => 14,
        ])
        ->assertSessionHasNoErrors();

    expect(Trial::where('lead_id', $lead->id)->count())->toBe(1);

    $trial = $existing->fresh();

    expect($trial->company_plan_id)->toBe($this->plan->id)
        ->and($trial->plan)->toBe('Growth')
        ->and($trial->isProvisioned())->toBeTrue()
        ->and(session('warning'))->toBeNull();
});

it('names the missing email instead of failing on the database', function () {
    $lead = dealAfterDemo($this, ['email' => null]);

    $this->actingAs($this->rep)
        ->post(route('company.crm.leads.create-trial', $lead), [
            'company_plan_id' => $this->plan->id,
        ])
        ->assertSessionHasNoErrors();

    $trial = Trial::where('lead_id', $lead->id)->firstOrFail();

    expect(session('warning'))->toContain('email address')
        ->and($trial->provisioning_error)->toContain('email address')
        ->and($trial->provisioning_error)->not->toContain('SQLSTATE')
        ->and($trial->isProvisioned())->toBeFalse();
});

it('provisions on retry once the email has been added', function () {
    $lead = dealAfterDemo($this, ['email' => null]);

    $this->actingAs($this->rep)->post(route('company.crm.leads.create-trial', $lead), [
        'company_plan_id' => $this->plan->id,
    ]);

    $trial = Trial::where('lead_id', $lead->id)->firstOrFail();
    $lead->update(['email' => 'late@chosenplan.test']);

    $this->actingAs($this->rep)
        ->post(route('company.crm.trials.retry', $trial))
        ->assertSessionHasNoErrors();

    expect($trial->fresh()->isProvisioned())->toBeTrue()
        ->and($trial->fresh()->provisioning_error)->toBeNull();
});
