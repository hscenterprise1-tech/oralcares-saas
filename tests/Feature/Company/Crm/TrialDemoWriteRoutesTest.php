<?php

use App\Models\Demo;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Trial;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Deleting a trial or demo, updating a trial's onboarding checklist, and refreshing its usage.
 * Deleting a trial is a manager's act; deleting a demo needs the lead; the checklist needs the right
 * to edit the lead; a usage refresh on a trial that has no environment says so and changes nothing.
 */
beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->admin = User::factory()->masterAdmin()->create(['organization_id' => $this->org->id]);
    $this->rep = grantCrmPermissions(User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]));
    $this->viewer = grantCrmPermissions(User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]), ['view-crm', 'view-leads', 'view-trials', 'view-demos']);
    $this->junior = grantCrmPermissions(User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]), ['view-crm', 'view-leads', 'view-trials', 'manage-trials', 'edit own leads']);
    $this->lead = Lead::factory()->create(['organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id]);
    $this->trial = Trial::factory()->create(['lead_id' => $this->lead->id]);
});

it('deletes a trial for a manager, and refuses a rep who is not one', function () {
    $this->lead->update(['assigned_user_id' => $this->junior->id]);
    $this->actingAs($this->junior)->delete(route('company.crm.trials.destroy', $this->trial))->assertForbidden();
    expect(Trial::count())->toBe(1);

    $this->actingAs($this->admin)->delete(route('company.crm.trials.destroy', $this->trial))->assertSessionHas('success');
    expect(Trial::count())->toBe(0);
});

it('stores the onboarding checklist, logs it on the deal, and refuses someone who cannot edit', function () {
    $checklist = [['label' => 'Import patients', 'completed' => true], ['label' => 'Train staff', 'completed' => false]];

    $this->actingAs($this->viewer)->post(route('company.crm.trials.checklist', $this->trial), ['checklist' => $checklist])->assertForbidden();
    expect($this->trial->fresh()->onboarding_checklist)->not->toEqual($checklist);

    $this->actingAs($this->rep)->post(route('company.crm.trials.checklist', $this->trial), ['checklist' => $checklist])->assertSessionHasNoErrors();

    expect($this->trial->fresh()->onboarding_checklist)->toEqual($checklist)
        ->and($this->lead->activities()->where('description', 'like', 'Trial onboarding checklist updated (1/2%')->count())->toBe(1);

    $this->actingAs($this->rep)->post(route('company.crm.trials.checklist', $this->trial), [])->assertSessionHasErrors('checklist');
});

it('says there is nothing to measure for a trial with no environment, and refuses a user who cannot see the trial', function () {
    $this->trial->update(['tenant_id' => null, 'clinic_id' => null]);

    $this->actingAs($this->rep)->post(route('company.crm.trials.sync-usage', $this->trial))->assertSessionHas('error');

    $outsider = grantCrmPermissions(User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => Organization::factory()->provider()->create()->id]));
    $this->actingAs($outsider)->post(route('company.crm.trials.sync-usage', $this->trial))->assertForbidden();
});

it('deletes a demo for someone who can reach its lead, and not for one who cannot', function () {
    $demo = Demo::factory()->create(['lead_id' => $this->lead->id]);
    $outsider = grantCrmPermissions(User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => Organization::factory()->provider()->create()->id]));

    $this->actingAs($outsider)->delete(route('company.crm.demos.destroy', $demo))->assertForbidden();
    expect(Demo::count())->toBe(1);

    $this->actingAs($this->rep)->delete(route('company.crm.demos.destroy', $demo))->assertSessionHas('success');
    expect(Demo::count())->toBe(0);
});
