<?php

declare(strict_types=1);

use App\Events\ClinicSetupChanged;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\ClinicOperatingHour;
use App\Models\CompanySubscription;
use App\Models\LoginHistory;
use App\Models\OnboardingProgress;
use App\Models\OnboardingSession;
use App\Models\OnboardingSessionStep;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientVisit;
use App\Models\User;
use App\OnboardingSessionStatus;
use App\OnboardingStepStatus;
use App\Services\CustomerSuccess\SetupProgressService;
use App\SubscriptionStatus;
use App\UserType;
use Database\Seeders\OnboardingTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * A customer's setup checklist reads what the clinic has actually done;
 * nobody on the company side ticks it.
 */
beforeEach(function () {
    $this->seed(OnboardingTemplateSeeder::class);

    $this->account = Organization::factory()->customer()->create();
    $this->clinic = Clinic::factory()->create(['organization_id' => $this->account->id]);
    $this->branch = Branch::factory()->main()->create(['clinic_id' => $this->clinic->id]);
    $this->owner = User::factory()->create(['organization_id' => $this->account->id, 'user_type' => UserType::ClinicUser, 'email_verified_at' => null]);
    $this->progress = OnboardingProgress::create([
        'organization_id' => $this->account->id,
        'current_step' => 'password_setup',
        'status' => 'pending',
        'completed_steps' => [],
    ]);
});

function syncSetup(): OnboardingProgress
{
    app(SetupProgressService::class)->sync(test()->account);

    return test()->progress->refresh();
}

function ownerSignsIn(): void
{
    LoginHistory::create(['user_id' => test()->owner->id, 'login_time' => now(), 'status' => 'success']);
}

/**
 * The clinic's guided setup with the named sections finished.
 *
 * @param  list<string>  $finished
 */
function guidedSetup(array $finished, OnboardingSessionStatus $status = OnboardingSessionStatus::InProgress): void
{
    $session = OnboardingSession::create([
        'clinic_id' => test()->clinic->id,
        'subject_key' => OnboardingSession::KIND_CLINIC,
        'kind' => OnboardingSession::KIND_CLINIC,
        'template_key' => 'dental',
        'template_version' => 1,
        'status' => $status,
        'current_step' => 'clinic_identity',
    ]);

    foreach (['clinic_identity', 'primary_branch', 'working_hours', 'staff_invitations', 'services'] as $position => $key) {
        OnboardingSessionStep::create([
            'onboarding_session_id' => $session->id,
            'clinic_id' => test()->clinic->id,
            'step_key' => $key,
            'position' => $position,
            'is_required' => true,
            'status' => in_array($key, $finished, true) ? OnboardingStepStatus::Completed : OnboardingStepStatus::Pending,
        ]);
    }
}

it('leaves every step open until the clinic does something', function () {
    $progress = syncSetup();

    expect($progress->status)->toBe('pending')
        ->and($progress->completed_steps)->toBe([]);
});

it('records the password step once the owner has signed in', function () {
    ownerSignsIn();

    $progress = syncSetup();

    expect($progress->completed_steps)->toBe(['password_setup'])
        ->and($progress->current_step)->toBe('organization_profile')
        ->and($progress->status)->toBe('in_progress');
});

it('takes steps from the guided setup, not from the hours created with the clinic', function () {
    ClinicOperatingHour::create(['clinic_id' => $this->clinic->id, 'branch_id' => $this->branch->id, 'day_of_week' => 1, 'open_time' => '09:00', 'close_time' => '18:00', 'is_closed' => false]);
    guidedSetup(['clinic_identity', 'primary_branch']);

    $progress = syncSetup();

    expect($progress->completed_steps)->toContain('organization_profile')
        ->not->toContain('branch_setup')
        ->not->toContain('admin_access')
        ->and($progress->status)->toBe('in_progress');
});

it('stays in setup while the guided setup is unfinished, even with every section done', function () {
    ownerSignsIn();
    guidedSetup(['clinic_identity', 'primary_branch', 'working_hours', 'staff_invitations', 'services']);

    $progress = syncSetup();

    expect($progress->completed_steps)->toContain('branch_setup', 'admin_access')
        ->not->toContain('go_live')
        ->and($progress->status)->toBe('in_progress');
});

it('goes live when the guided setup is finished', function () {
    guidedSetup(['clinic_identity'], OnboardingSessionStatus::Completed);

    $progress = syncSetup();

    expect($progress->status)->toBe('completed')
        ->and($progress->completed_steps)->toContain('password_setup', 'branch_setup', 'admin_access', 'go_live');
});

it('goes live as soon as the clinic is seeing patients', function () {
    PatientVisit::factory()->create([
        'clinic_id' => $this->clinic->id,
        'branch_id' => $this->branch->id,
        'patient_id' => Patient::factory()->create(['clinic_id' => $this->clinic->id])->id,
    ]);

    expect(syncSetup()->status)->toBe('completed');
});

it('reads an older clinic without a guided setup from what it holds', function () {
    ownerSignsIn();
    $this->clinic->update(['contact_phone' => '+910000000000']);
    ClinicOperatingHour::create(['clinic_id' => $this->clinic->id, 'branch_id' => $this->branch->id, 'day_of_week' => 1, 'open_time' => '09:00', 'close_time' => '18:00', 'is_closed' => false]);

    expect(syncSetup()->status)->toBe('in_progress');

    $colleague = User::factory()->create(['organization_id' => $this->account->id, 'user_type' => UserType::CompanyUser]);
    ClinicEmployee::create(['clinic_id' => $this->clinic->id, 'user_id' => $colleague->id, 'name' => $colleague->name, 'email' => $colleague->email]);

    expect(syncSetup()->status)->toBe('completed');
});

it('never sends a live account back into setup', function () {
    $this->progress->update(['status' => 'completed', 'current_step' => 'go_live']);
    guidedSetup([]);

    expect(syncSetup()->status)->toBe('completed');
});

it('fills the steps of an account already live without moving its go-live date', function () {
    $this->progress->forceFill(['status' => 'completed', 'completed_steps' => [], 'updated_at' => now()->subMonths(3)])->saveQuietly();
    $wentLive = $this->progress->refresh()->updated_at;

    $progress = syncSetup();

    expect($progress->completed_steps)->toContain('password_setup', 'go_live')
        ->and($progress->updated_at->eq($wentLive))->toBeTrue();
});

it('brings Customer Success up to date as soon as the clinic moves', function () {
    CompanySubscription::create([
        'organization_id' => $this->account->id,
        'status' => SubscriptionStatus::Active,
        'starts_at' => now(),
        'ends_at' => now()->addYear(),
    ]);
    ownerSignsIn();

    event(new ClinicSetupChanged($this->clinic->id));

    expect($this->progress->refresh()->completed_steps)->toContain('password_setup')
        ->and($this->account->fresh()->snapshot->onboarding_status)->toBe('in_progress');
});

it('checks only the accounts still in setup during the day', function () {
    $live = Organization::factory()->customer()->create();
    OnboardingProgress::create(['organization_id' => $live->id, 'current_step' => 'go_live', 'status' => 'completed', 'completed_steps' => []]);
    ownerSignsIn();

    $this->artisan('cs:snapshots:refresh', ['--open-setups' => true])
        ->expectsOutputToContain('Checked 1 accounts still in setup.')
        ->assertSuccessful();

    expect($this->progress->refresh()->completed_steps)->toContain('password_setup');
});

it('marks a clinic on trial apart from one that has bought', function () {
    $viewer = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $subscription = CompanySubscription::factory()->create(['organization_id' => $this->account->id, 'clinic_id' => $this->clinic->id, 'trial_ends_at' => now()->addWeek()]);

    $this->actingAs($viewer)->get(route('company.customer-success.setup.index'))
        ->assertInertia(fn ($page) => $page->where('rows.0.is_trial', true));

    $subscription->update(['trial_ends_at' => null]);

    $this->actingAs($viewer)->get(route('company.customer-success.setup.index'))
        ->assertInertia(fn ($page) => $page->where('rows.0.is_trial', false));
});
