<?php

use App\Models\OnboardingProgress;
use App\Models\OnboardingTemplate;
use App\Models\Organization;
use App\Models\User;
use App\OrganizationRole;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * The deferred `onboarding` prop of Account 360, asked for the way the page asks
 * for it after it has loaded.
 *
 * @return array<string, mixed>
 */
function onboardingPropFor(Organization $customer): array
{
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);

    $version = test()->actingAs($admin)->get(route('company.customer-success.accounts.show', $customer))->viewData('page')['version'] ?? '';

    return test()->actingAs($admin)
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
            'X-Inertia-Partial-Component' => 'Company/CustomerSuccess/Accounts/Show',
            'X-Inertia-Partial-Data' => 'onboarding',
        ])
        ->get(route('company.customer-success.accounts.show', $customer))
        ->json('props.onboarding');
}

beforeEach(function () {
    Organization::factory()->provider()->create();
    $this->customer = Organization::factory()->create(['role' => OrganizationRole::Customer]);
    $this->template = OnboardingTemplate::create(['name' => 'Default', 'clinic_type' => null, 'is_default' => true]);
    foreach (['admin_setup', 'branding', 'go_live'] as $position => $key) {
        $this->template->steps()->create(['step_key' => $key, 'label' => ucfirst($key), 'position' => $position, 'is_required' => true]);
    }
    $this->template->load('steps');
});

it('shows every step as done once the onboarding is completed, even when none was ticked', function () {
    OnboardingProgress::create([
        'organization_id' => $this->customer->id, 'onboarding_template_id' => $this->template?->id,
        'current_step' => 'go_live', 'status' => 'completed', 'completed_steps' => [],
    ]);

    $prop = onboardingPropFor($this->customer);

    expect($prop['status'])->toBe('completed')
        ->and($prop['steps'])->not->toBeEmpty()
        ->and($prop['completed_steps'])->toBe(collect($prop['steps'])->pluck('key')->all());
});

it('leaves an onboarding in progress with only the steps that were ticked', function () {
    $first = 'admin_setup';

    OnboardingProgress::create([
        'organization_id' => $this->customer->id, 'onboarding_template_id' => $this->template?->id,
        'current_step' => $first, 'status' => 'in_progress', 'completed_steps' => [$first],
    ]);

    $prop = onboardingPropFor($this->customer);

    expect($prop['completed_steps'])->toBe([$first]);
});

function completeStep(Organization $customer, array $data)
{
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);

    return test()->actingAs($admin)->post(route('company.customer-success.accounts.onboarding.complete-step', $customer), $data);
}

it('refuses a step that is not part of the account template', function () {
    OnboardingProgress::create([
        'organization_id' => $this->customer->id, 'onboarding_template_id' => $this->template->id,
        'current_step' => 'admin_setup', 'status' => 'in_progress', 'completed_steps' => [],
    ]);

    completeStep($this->customer, ['step' => 'made_up_step'])->assertSessionHasErrors('step');

    expect(OnboardingProgress::first()->completed_steps)->toBe([]);
});

it('does not finish the onboarding just because the last step was ticked', function () {
    OnboardingProgress::create([
        'organization_id' => $this->customer->id, 'onboarding_template_id' => $this->template->id,
        'current_step' => 'go_live', 'status' => 'in_progress', 'completed_steps' => [],
    ]);

    completeStep($this->customer, ['step' => 'go_live'])->assertSessionHasNoErrors();

    expect(OnboardingProgress::first()->status)->toBe('in_progress');
});

it('finishes the onboarding once every required step is ticked', function () {
    OnboardingProgress::create([
        'organization_id' => $this->customer->id, 'onboarding_template_id' => $this->template->id,
        'current_step' => 'go_live', 'status' => 'in_progress', 'completed_steps' => ['admin_setup', 'branding'],
    ]);

    completeStep($this->customer, ['step' => 'go_live']);

    expect(OnboardingProgress::first()->status)->toBe('completed');
});

it('keeps a live account live when someone ticks a step later', function () {
    OnboardingProgress::create([
        'organization_id' => $this->customer->id, 'onboarding_template_id' => $this->template->id,
        'current_step' => 'go_live', 'status' => 'completed', 'completed_steps' => ['admin_setup', 'branding', 'go_live'],
    ]);

    completeStep($this->customer, ['step' => 'branding', 'next_step' => 'go_live'])->assertSessionHasErrors('step');

    expect(OnboardingProgress::first()->status)->toBe('completed');
});

it('limits how often the welcome invite can be resent', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);

    foreach (range(1, 5) as $ignored) {
        test()->actingAs($admin)->post(route('company.customer-success.accounts.onboarding.resend-invite', $this->customer));
    }

    test()->actingAs($admin)->post(route('company.customer-success.accounts.onboarding.resend-invite', $this->customer))
        ->assertStatus(429);
});
