<?php

use App\Models\MarketingAutomation;
use App\Models\Organization;
use App\Services\Marketing\WhatsAppAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
});

function connectNumber(int $orgId, string $phoneNumberId, array $extra = []): void
{
    app(WhatsAppAccountService::class)->saveAccount($orgId, array_merge([
        'phone_number_id' => $phoneNumberId,
        'business_account_id' => 'WABA1',
    ], $extra));
}

it('switches on both reply automations when the first marketing number is connected', function () {
    connectNumber($this->org->id, '1000001');

    $automations = MarketingAutomation::where('organization_id', $this->org->id)->get();

    expect($automations->pluck('trigger_type')->unique()->all())->toBe(['whatsapp.button_reply'])
        ->and($automations)->toHaveCount(2)
        ->and($automations->pluck('status')->unique()->all())->toBe(['active']);
});

it('does not add them again for a second number, or bring back ones that were archived', function () {
    connectNumber($this->org->id, '1000001');
    MarketingAutomation::where('organization_id', $this->org->id)->update(['status' => 'archived']);

    connectNumber($this->org->id, '1000002');

    expect(MarketingAutomation::where('organization_id', $this->org->id)->where('status', 'active')->count())->toBe(0);
});

it('does not install them for a number that is not for marketing', function () {
    connectNumber($this->org->id, '1000003', ['purpose' => 'support']);

    expect(MarketingAutomation::where('organization_id', $this->org->id)->count())->toBe(0);
});

it('does not duplicate them when the same number is saved again', function () {
    connectNumber($this->org->id, '1000001');
    connectNumber($this->org->id, '1000001');

    expect(MarketingAutomation::where('organization_id', $this->org->id)->count())->toBe(2);
});
