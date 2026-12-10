<?php

use App\Models\Demo;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Trial;
use App\Models\User;
use App\Services\LeadWorkspaceService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->org->id,
    ]), ['view-crm', 'view-leads', 'view-demos', 'view-trials', 'edit own leads', 'create leads', 'view-quotations', 'manage-trials', 'trials.provision']);

    $this->complete = Lead::factory()->create([
        'organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id,
        'address' => '12 MG Road', 'city' => 'Pune', 'state' => 'Maharashtra',
    ]);
    $this->bare = Lead::factory()->create([
        'organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id,
        'company_name' => 'Bare Clinic', 'address' => null, 'city' => null, 'state' => null,
    ]);
});

function demoRequest(Lead $lead, ?User $as = null)
{
    return test()->actingAs($as ?? test()->rep)->post(route('company.crm.demos.store'), [
        'lead_id' => $lead->id,
        'scheduled_at' => now()->addDays(2)->toDateTimeString(),
        'meeting_platform' => 'google_meet',
        'meeting_link' => 'https://meet.google.com/abc-defg-hij',
    ]);
}

it('will not schedule a demo until the address, city and state are on file', function () {
    demoRequest($this->bare)->assertSessionHasErrors('address');

    expect(session('errors')->first('address'))->toContain("Bare Clinic's address")
        ->and(Demo::count())->toBe(0);

    demoRequest($this->complete)->assertSessionHasNoErrors();
    expect(Demo::count())->toBe(1);
});

it('treats a missing city or state, or a blank, as incomplete', function (array $missing) {
    $this->complete->update($missing);

    expect(fn () => app(LeadWorkspaceService::class)->scheduleDemo($this->complete->fresh(), ['scheduled_at' => now()->addDay()->toDateTimeString()], $this->rep))
        ->toThrow(ValidationException::class);
})->with([
    'no city' => [['city' => null]],
    'no state' => [['state' => null]],
    'blank address' => [['address' => '']],
]);

it('will not start a trial for a lead with no address either', function () {
    $this->actingAs($this->rep)->post(route('company.crm.leads.create-trial', $this->bare), ['duration_days' => 14])
        ->assertSessionHasErrors('address');

    expect(Trial::count())->toBe(0);

    $this->actingAs($this->rep)->post(route('company.crm.leads.create-trial', $this->complete), ['duration_days' => 14])
        ->assertSessionHasNoErrors();
    expect(Trial::where('lead_id', $this->complete->id)->exists())->toBeTrue();
});

it('lets the address be added and then the demo goes ahead', function () {
    demoRequest($this->bare)->assertSessionHasErrors('address');

    $this->bare->update(['address' => '5 FC Road', 'city' => 'Pune', 'state' => 'Maharashtra']);

    demoRequest($this->bare)->assertSessionHasNoErrors();
    expect(Demo::where('lead_id', $this->bare->id)->exists())->toBeTrue();
});

it('lists open deals with no address under one filter, and agrees with the refusal', function () {
    $lost = Lead::factory()->create([
        'organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id,
        'status' => 'lost', 'address' => null, 'city' => null, 'state' => null,
    ]);

    $this->actingAs($this->rep)
        ->get(route('company.crm.deals.index', ['missing_address' => 1]))
        ->assertInertia(fn ($page) => $page->has('deals.data', 1)->where('deals.data.0.id', $this->bare->id));

    expect($lost->has_complete_address)->toBeFalse()
        ->and($this->bare->has_complete_address)->toBeFalse()
        ->and($this->complete->has_complete_address)->toBeTrue();
});

it('has no lead left on the duplicate manual source', function () {
    expect(Lead::where('source', 'manual')->count())->toBe(0);
});
