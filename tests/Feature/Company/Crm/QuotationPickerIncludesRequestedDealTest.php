<?php

use App\LeadStatus;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * The deal page's Closing card links to Commercials with `?new=<deal id>`. The
 * picker only lists the first 200 deals by name, so on a real book the deal
 * the rep came from was usually not in it.
 */
beforeEach(function () {
    $this->org = Organization::factory()->create();
    $this->admin = User::factory()->masterAdmin()->create(['organization_id' => $this->org->id]);
});

function pickerLeadIds($response): array
{
    return collect($response->viewData('page')['props']['leads'])->pluck('id')->all();
}

it('offers the requested deal even when it falls outside the first 200 by name', function () {
    Lead::factory()->count(205)->sequence(fn ($s) => [
        'organization_id' => $this->org->id,
        'company_name' => sprintf('A Clinic %03d', $s->index),
        'status' => LeadStatus::Negotiation->value,
    ])->create();

    $late = Lead::factory()->create([
        'organization_id' => $this->org->id,
        'company_name' => 'Zed Dental',
        'status' => LeadStatus::Negotiation->value,
    ]);

    $without = $this->actingAs($this->admin)->get(route('company.crm.quotations.index'));
    $with = $this->actingAs($this->admin)->get(route('company.crm.quotations.index', ['new' => $late->id]));

    expect(pickerLeadIds($without))->not->toContain($late->id)
        ->and(pickerLeadIds($with))->toContain($late->id)
        ->and(pickerLeadIds($with)[0])->toBe($late->id);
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
