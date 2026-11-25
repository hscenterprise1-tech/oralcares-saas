<?php

use App\Models\MarketingWhatsAppAccount;
use App\Models\Organization;
use App\Models\User;
use App\Services\Marketing\WhatsAppAccountService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id, 'provider' => 'meta', 'phone_number_id' => '555000111',
        'status' => 'connected', 'access_token_encrypted' => Crypt::encryptString('real-looking-token'),
    ]);
});

it('stores the quality rating and the daily limit Meta reports', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['quality_rating' => 'YELLOW', 'messaging_limit_tier' => 'TIER_10K'])]);

    expect(app(WhatsAppAccountService::class)->refreshHealth($this->account))->toBeTrue();

    $metadata = $this->account->fresh()->metadata;
    expect($metadata['quality_rating'])->toBe('YELLOW')
        ->and($metadata['messaging_limit'])->toBe(10000)
        ->and($metadata['health_checked_at'])->not->toBeNull();
});

it('keeps the last known rating when Meta cannot be reached', function () {
    $this->account->update(['metadata' => ['quality_rating' => 'GREEN', 'messaging_limit' => 1000]]);
    Http::fake(['graph.facebook.com/*' => Http::response([], 500)]);

    expect(app(WhatsAppAccountService::class)->refreshHealth($this->account))->toBeFalse();
    expect($this->account->fresh()->metadata['quality_rating'])->toBe('GREEN');
});

it('refreshes every connected number from the command and skips the disconnected ones', function () {
    $other = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id, 'provider' => 'meta', 'phone_number_id' => '555000222',
        'status' => 'disconnected', 'access_token_encrypted' => Crypt::encryptString('real-looking-token'),
    ]);
    Http::fake(['graph.facebook.com/*' => Http::response(['quality_rating' => 'GREEN', 'messaging_limit_tier' => 'TIER_1K'])]);

    $this->artisan('whatsapp:refresh-health')->expectsOutput('Checked 1 number(s).')->assertSuccessful();

    expect($this->account->fresh()->metadata['quality_rating'])->toBe('GREEN')
        ->and($other->fresh()->metadata)->toBeNull();
});

it('shows the rating and limit on the WhatsApp page', function () {
    $this->account->update(['metadata' => ['quality_rating' => 'RED', 'messaging_limit' => 250]]);
    $user = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($user);

    $this->actingAs($user)->get(route('company.marketing.whatsapp.index'))
        ->assertInertia(fn ($page) => $page->where('accounts.0.quality_rating', 'RED')->where('accounts.0.messaging_limit', 250));
});
