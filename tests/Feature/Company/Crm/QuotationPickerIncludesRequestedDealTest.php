<?php

use App\LeadStatus;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * The new quotation's deal picker. It opens with the most recently worked deals
 * (plus the one asked for by `?new=<deal id>`, which the deal page's Closing
 * card links with) and searches every open deal by name. It used to be a list
 * of the first 200 by name, which left most of a real book unpickable.
 */
beforeEach(function () {
    $this->org = Organization::factory()->create();
    $this->admin = User::factory()->masterAdmin()->create(['organization_id' => $this->org->id]);
});

function pickerLeadIds($response): array
{
    return collect($response->viewData('page')['props']['leads'])->pluck('id')->all();
}

it('offers the requested deal even when it is not among the recently worked ones', function () {
    Lead::factory()->count(25)->sequence(fn ($s) => [
        'organization_id' => $this->org->id,
        'company_name' => sprintf('A Clinic %03d', $s->index),
        'status' => LeadStatus::Negotiation->value,
    ])->create();

    $late = Lead::factory()->create([
        'organization_id' => $this->org->id,
        'company_name' => 'Zed Dental',
        'status' => LeadStatus::Negotiation->value,
        'updated_at' => now()->subYear(),
    ]);

    $without = $this->actingAs($this->admin)->get(route('company.crm.quotations.index'));
    $with = $this->actingAs($this->admin)->get(route('company.crm.quotations.index', ['new' => $late->id]));

    expect(pickerLeadIds($without))->not->toContain($late->id)
        ->and(pickerLeadIds($with))->toContain($late->id)
        ->and(pickerLeadIds($with)[0])->toBe($late->id);
});

it('finds any open deal by part of its clinic or contact name, and no closed one', function () {
    $lead = fn (string $company, string $contact, LeadStatus $status) => Lead::factory()->create([
        'organization_id' => $this->org->id,
        'company_name' => $company,
        'contact_name' => $contact,
        'status' => $status->value,
    ]);

    $contains = $lead('Bright Smile Dental', 'Dr. Rao', LeadStatus::Negotiation);
    $starts = $lead('Smile Studio', 'Dr. Iyer', LeadStatus::Negotiation);
    $byContact = $lead('City Care', 'Dr. Smileson', LeadStatus::Negotiation);
    $lead('Smile Won Clinic', 'Dr. Das', LeadStatus::Won);
    $lead('Apex Physio', 'Dr. Khan', LeadStatus::Negotiation);

    $ids = collect($this->actingAs($this->admin)
        ->getJson(route('company.crm.quotations.deal-options', ['q' => 'smile']))
        ->assertOk()
        ->json('deals'))->pluck('id');

    expect($ids->first())->toBe($starts->id)
        ->and($ids->sort()->values()->all())->toBe(collect([$contains->id, $starts->id, $byContact->id])->sort()->values()->all());
});

it('treats a percent sign in the search as text, not as a wildcard', function () {
    Lead::factory()->create([
        'organization_id' => $this->org->id,
        'company_name' => 'Bright Smile Dental',
        'status' => LeadStatus::Negotiation->value,
    ]);

    $this->actingAs($this->admin)
        ->getJson(route('company.crm.quotations.deal-options', ['q' => '%']))
        ->assertOk()
        ->assertJsonCount(0, 'deals');
});

it('does not search deals for someone who cannot raise a quotation', function () {
    $outsider = User::factory()->create(['organization_id' => $this->org->id]);

    $this->actingAs($outsider)
        ->getJson(route('company.crm.quotations.deal-options', ['q' => 'smile']))
        ->assertForbidden();
});

it('does not offer a requested deal that is already won', function () {
    $won = Lead::factory()->create([
        'organization_id' => $this->org->id,
        'company_name' => 'Zed Won Dental',
        'status' => LeadStatus::Won->value,
    ]);

    $response = $this->actingAs($this->admin)->get(route('company.crm.quotations.index', ['new' => $won->id]));

    expect(pickerLeadIds($response))->not->toContain($won->id);
});
