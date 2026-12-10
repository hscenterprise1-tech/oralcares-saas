<?php

use App\ActivityType;
use App\LeadStatus;
use App\Models\CompanyPlan;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id,
    ]), ['view-crm', 'view-leads', 'view-all-leads', 'edit own leads']);
    $this->lead = Lead::factory()->create(['organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id]);
    $this->plan = CompanyPlan::factory()->create(['price' => 5000, 'billing_period' => 'monthly']);
});

it('sets the deal package from the deal page and values the deal at it', function () {
    $this->actingAs($this->rep)
        ->put(route('company.crm.leads.package', $this->lead), ['selected_plan_id' => $this->plan->id])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    /* ₹60,000 a year with GST inside it; the deal is worth what is left without the tax. */
    expect($this->lead->fresh()->selected_plan_id)->toBe($this->plan->id)
        ->and((float) $this->lead->fresh()->expected_arr)->toBe(50847.46);
});

it('refuses a package that is not on sale, or none at all', function () {
    $retired = CompanyPlan::factory()->create(['is_active' => false]);

    $this->actingAs($this->rep)->put(route('company.crm.leads.package', $this->lead), ['selected_plan_id' => $retired->id])
        ->assertSessionHasErrors('selected_plan_id');
    $this->actingAs($this->rep)->put(route('company.crm.leads.package', $this->lead), [])
        ->assertSessionHasErrors('selected_plan_id');

    expect($this->lead->fresh()->selected_plan_id)->toBeNull();
});

it('keeps a user who cannot edit the deal from changing its package', function () {
    $viewer = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id,
    ]), ['view-crm', 'view-leads']);

    $this->actingAs($viewer)->put(route('company.crm.leads.package', $this->lead), ['selected_plan_id' => $this->plan->id])
        ->assertForbidden();
});

it('sends the people, what is known about the clinic and every task with the deal page', function () {
    Contact::factory()->create(['lead_id' => $this->lead->id, 'first_name' => 'Anita', 'last_name' => 'Rao', 'is_primary' => true]);
    $this->lead->update(['expected_users' => 12, 'current_software' => 'Practo']);
    Task::factory()->for($this->lead, 'taskable')->create(['title' => 'Send the proposal']);

    $this->actingAs($this->rep)->get(route('company.crm.leads.show', $this->lead))
        ->assertInertia(fn ($page) => $page
            ->where('people.0.name', 'Anita Rao')
            ->where('people.0.is_primary', true)
            ->where('deal.needs.expected_users', 12)
            ->where('deal.needs.current_software', 'Practo')
            ->where('now.tasks.0.title', 'Send the proposal'));
});

it('tells the story of an open deal: steps behind it, the current one, and what is ahead', function () {
    $this->lead->update(['status' => LeadStatus::DemoScheduled]);
    $this->lead->activities()->create(['user_id' => $this->rep->id, 'type' => ActivityType::Call, 'description' => 'Called']);

    $this->actingAs($this->rep)->get(route('company.crm.leads.show', $this->lead))
        ->assertInertia(fn ($page) => $page
            ->where('journey.path.0.state', 'done')
            ->where('journey.path.1.state', 'done')
            ->where('journey.path.2.state', 'current')
            ->where('journey.path.3.state', 'upcoming')
            ->where('journey.outcome', null));
});

it('shows how a lost deal ended and how far it got', function () {
    $this->lead->update(['status' => LeadStatus::Lost, 'lost_competitor' => 'Practo', 'lost_at' => now()]);

    $this->actingAs($this->rep)->get(route('company.crm.leads.show', $this->lead))
        ->assertInertia(fn ($page) => $page
            ->where('journey.outcome.kind', 'lost')
            ->where('journey.outcome.competitor', 'Practo')
            ->where('journey.path.0.state', 'stopped'));
});

it('shows a won deal as the customer it became', function () {
    $customer = Organization::factory()->create(['name' => 'Sunrise Clinic']);
    $this->lead->update(['status' => LeadStatus::Won, 'customer_organization_id' => $customer->id, 'stage_entered_at' => now()]);

    $this->actingAs($this->rep)->get(route('company.crm.leads.show', $this->lead))
        ->assertInertia(fn ($page) => $page
            ->where('journey.outcome.kind', 'won')
            ->where('journey.outcome.customer.name', 'Sunrise Clinic')
            ->where('journey.path.5.state', 'done'));
});
