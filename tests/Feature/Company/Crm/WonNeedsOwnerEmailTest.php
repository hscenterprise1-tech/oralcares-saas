<?php

use App\Models\Lead;
use App\Services\CRM\DealStageService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A new customer is invited by e-mail. A deal with none used to be taken to Won on payment and then fail to
 * provision with nobody to invite, leaving a paid, won deal with no customer behind it.
 */
function settledDeal(array $attributes): Lead
{
    $lead = Mockery::mock(Lead::class)->makePartial();
    $lead->forceFill($attributes);
    $lead->shouldReceive('hasApprovedPaidQuotation')->andReturn(true);

    return $lead;
}

it('does not call a deal won while it has no owner email', function () {
    $stages = app(DealStageService::class);

    expect($stages->requirementMet(settledDeal(['email' => null]), 'won'))->toBeFalse()
        ->and($stages->requirementMet(settledDeal(['email' => 'owner@example.test']), 'won'))->toBeTrue();
});

it('lets a deal that already belongs to a customer be won without an email', function () {
    expect(app(DealStageService::class)->requirementMet(settledDeal(['email' => null, 'customer_organization_id' => 7]), 'won'))->toBeTrue()
        ->and(DealStageService::lacksOwnerEmail(Lead::factory()->make(['email' => '', 'customer_organization_id' => null])))->toBeTrue();
});
