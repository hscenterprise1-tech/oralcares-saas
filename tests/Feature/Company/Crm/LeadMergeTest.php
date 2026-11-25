<?php

use App\ActivityType;
use App\Models\CompanyQuotation;
use App\Models\Contact;
use App\Models\Demo;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id,
    ]), ['view-crm', 'view-leads', 'edit own leads', 'create leads']);

    $this->keep = Lead::factory()->create([
        'organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id,
        'company_name' => 'Smile Dental', 'email' => null,
    ]);
    $this->dupe = Lead::factory()->create([
        'organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id,
        'company_name' => 'Smile Dental Clinic', 'email' => 'owner@smile.test',
    ]);
});

function mergeLeads(Lead $keep, Lead $dupe)
{
    return test()->actingAs(test()->rep)->post(route('company.crm.leads.merge', $keep), ['merge_lead_id' => $dupe->id]);
}

it('moves activity, tasks, demos and contacts onto the kept deal and removes the duplicate', function () {
    $this->dupe->activities()->create(['user_id' => $this->rep->id, 'type' => ActivityType::Note, 'description' => 'Spoke to owner']);
    $demo = Demo::factory()->create(['lead_id' => $this->dupe->id]);
    $contact = Contact::factory()->create(['lead_id' => $this->dupe->id]);

    mergeLeads($this->keep, $this->dupe)->assertSessionHas('success');

    expect($this->keep->activities()->where('description', 'Spoke to owner')->exists())->toBeTrue()
        ->and($demo->fresh()->lead_id)->toBe($this->keep->id)
        ->and($contact->fresh()->lead_id)->toBe($this->keep->id)
        ->and(Lead::find($this->dupe->id))->toBeNull()
        ->and($this->keep->fresh()->email)->toBe('owner@smile.test');
});

it('leaves a note on the kept deal saying what was merged', function () {
    mergeLeads($this->keep, $this->dupe);

    expect($this->keep->activities()->where('description', 'like', '%Merged duplicate deal "Smile Dental Clinic"%')->exists())->toBeTrue();
    $this->assertDatabaseHas('security_audit_logs', ['event' => 'crm.leads_merged']);
});

it('refuses a duplicate that already has a quotation, and says why', function () {
    CompanyQuotation::factory()->create(['lead_id' => $this->dupe->id]);

    mergeLeads($this->keep, $this->dupe)->assertSessionHasErrors('merge_lead_id');

    expect(Lead::find($this->dupe->id))->not->toBeNull();
});

it('refuses to merge a deal into itself', function () {
    mergeLeads($this->keep, $this->keep)->assertSessionHasErrors('merge_lead_id');

    expect(Lead::find($this->keep->id))->not->toBeNull();
});

it('refuses a deal from another organisation', function () {
    $stranger = Lead::factory()->create(['organization_id' => Organization::factory()->provider()->create()->id]);

    mergeLeads($this->keep, $stranger)->assertNotFound();

    expect(Lead::find($stranger->id))->not->toBeNull();
});

it('keeps a user without edit rights from merging', function () {
    $reader = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id,
    ]), ['view-crm', 'view-leads']);

    $this->actingAs($reader)->post(route('company.crm.leads.merge', $this->keep), ['merge_lead_id' => $this->dupe->id])->assertForbidden();
});

it('offers only deals of the same organisation as candidates', function () {
    Lead::factory()->create(['organization_id' => Organization::factory()->provider()->create()->id, 'company_name' => 'Smile Elsewhere']);

    $this->actingAs($this->rep)->getJson(route('company.crm.leads.merge-candidates', [$this->keep, 'q' => 'Smile']))
        ->assertOk()->assertJsonCount(1)->assertJsonPath('0.company_name', 'Smile Dental Clinic');
});
