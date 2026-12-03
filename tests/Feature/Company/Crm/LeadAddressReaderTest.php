<?php

use App\LeadStatus;
use App\Models\GeoCity;
use App\Models\GeoCountry;
use App\Models\GeoDistrict;
use App\Models\GeoPincode;
use App\Models\GeoState;
use App\Models\Lead;
use App\Models\MarketingWhatsAppAccount;
use App\Models\Organization;
use App\Services\CRM\CrmSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]])]);
    Queue::fake();

    $country = GeoCountry::create(['code' => 'IN', 'name' => 'India']);
    $state = GeoState::create(['country_id' => $country->id, 'code' => 'RJ', 'name' => 'Rajasthan']);
    $district = GeoDistrict::create(['state_id' => $state->id, 'name' => 'Jaipur']);
    $city = GeoCity::create(['state_id' => $state->id, 'district_id' => $district->id, 'name' => 'Jaipur', 'slug' => 'jaipur']);
    GeoPincode::create(['pincode' => '302017', 'city_id' => $city->id, 'district_id' => $district->id, 'state_id' => $state->id]);

    $this->org = Organization::factory()->create();
    MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id, 'provider' => 'meta', 'phone_number_id' => '9990001111', 'status' => 'connected',
    ]);
    $this->lead = Lead::factory()->create([
        'organization_id' => $this->org->id, 'phone' => '98765 43210', 'status' => LeadStatus::Contacted,
        'address' => null, 'area' => null, 'city' => null, 'state' => null, 'country' => null, 'postal_code' => null,
    ]);

    $this->reply = fn (string $text) => $this->postJson(route('webhooks.whatsapp.handle'), ['entry' => [['changes' => [['value' => [
        'metadata' => ['phone_number_id' => '9990001111'],
        'messages' => [['from' => '919876543210', 'id' => 'wamid.'.md5($text), 'timestamp' => time(), 'type' => 'text', 'text' => ['body' => $text]]],
    ]]]]]])->assertOk();
});

it('fills the deal from a reply that carries the clinic address', function () {
    ($this->reply)("My clinic address is: 12 Tonk Road,\nNear City Mall, Jaipur 302017");

    $lead = $this->lead->fresh();

    expect($lead->address)->toBe('12 Tonk Road, Near City Mall')
        ->and($lead->city)->toBe('Jaipur')
        ->and($lead->state)->toBe('Rajasthan')
        ->and($lead->postal_code)->toBe('302017')
        ->and($lead->has_complete_address)->toBeTrue()
        ->and($lead->activities()->where('properties->automation', 'address_read')->count())->toBe(1);
});

it('takes the city and state from a pincode sent on its own, and leaves the street to be asked', function () {
    ($this->reply)('302 017');

    $lead = $this->lead->fresh();

    expect($lead->city)->toBe('Jaipur')
        ->and($lead->postal_code)->toBe('302017')
        ->and($lead->address)->toBeNull()
        ->and($lead->has_complete_address)->toBeFalse();
});

it('never replaces what somebody already typed', function () {
    $this->lead->update(['city' => 'Ajmer']);

    ($this->reply)('Shop 4, Vaishali Nagar, 302017');

    $lead = $this->lead->fresh();

    expect($lead->city)->toBe('Ajmer')
        ->and($lead->address)->toBe('Shop 4, Vaishali Nagar')
        // Jaipur's state is not attached to a deal that says another city.
        ->and($lead->state)->toBeNull();
});

it('leaves the deal alone when the message is not an address', function (string $text) {
    ($this->reply)($text);

    expect($this->lead->fresh()->only(['address', 'city', 'postal_code']))
        ->toBe(['address' => null, 'city' => null, 'postal_code' => null]);
})->with([
    'a price' => 'Our budget is 150000 only',
    'a phone number' => 'Call me on 9876501234 near evening',
    'no pincode' => 'We are on Tonk Road, Jaipur',
]);

it('does not touch a closed deal', function () {
    $this->lead->update(['status' => LeadStatus::Lost]);

    ($this->reply)('12 Tonk Road, Jaipur 302017');

    expect($this->lead->fresh()->postal_code)->toBeNull();
});

it('reads nothing once the organisation switches it off', function () {
    app(CrmSettingsService::class)->update($this->org->id, ['read_whatsapp_addresses' => false]);

    ($this->reply)('12 Tonk Road, Jaipur 302017');

    expect($this->lead->fresh()->postal_code)->toBeNull();
});
