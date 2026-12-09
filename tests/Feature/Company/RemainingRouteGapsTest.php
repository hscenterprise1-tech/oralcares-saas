<?php

use App\Models\Activity;
use App\Models\Clinic;
use App\Models\Lead;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppMessage;
use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

/**
 * The last Company routes with neither a test nor a browser run: the public status pages, the legacy
 * organisation address, the two "log it on the deal" writes and two JSON look-ups.
 */
beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->rep = grantCrmPermissions(User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]));
    $this->viewer = grantCrmPermissions(User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]), ['view-crm', 'view-leads']);
    $this->nobody = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    $this->lead = Lead::factory()->create(['organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id, 'phone' => '9800000001', 'company_name' => 'Gap Dental']);
});

it('shows the public status pages to anyone, signed in or not', function (string $route, string $component) {
    $this->get(route($route))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component($component));
    $this->actingAs($this->nobody)->get(route($route))->assertOk();
})->with([
    ['company.session-timeout', 'Auth/SessionTimeout'],
    ['company.session-expired', 'Auth/SessionExpired'],
    ['company.unauthorized', 'Auth/Unauthorized'],
    ['company.error.403', 'Auth/Error403'],
    ['company.error.404', 'Auth/Error404'],
    ['company.error.500', 'Auth/Error500'],
    ['company.maintenance', 'Auth/Maintenance'],
    ['company.offline', 'Auth/Offline'],
    ['company.browser-unsupported', 'Auth/BrowserUnsupported'],
]);

it('forwards the old organisation address only to someone who may see the account', function () {
    $customer = Organization::factory()->create();

    $this->actingAs($this->nobody)->get(route('company.crm.organizations.show', $customer))->assertForbidden();
    $this->actingAs(User::factory()->masterAdmin()->create(['organization_id' => $this->org->id]))
        ->get(route('company.crm.organizations.show', $customer))
        ->assertRedirect("/company/customer-success/accounts/{$customer->id}");
});

it('records a logged communication on the deal, and refuses someone who cannot edit it', function () {
    $payload = ['type' => 'note', 'summary' => 'Asked for a callback on Friday'];

    $this->actingAs($this->viewer)->post(route('company.crm.leads.communications', $this->lead), $payload)->assertForbidden();
    expect(Activity::where('description', 'like', '%callback on Friday%')->exists())->toBeFalse();

    $this->actingAs($this->rep)->post(route('company.crm.leads.communications', $this->lead), $payload)->assertSessionHasNoErrors();
    expect(Activity::where('description', 'like', '%callback on Friday%')->exists())->toBeTrue();

    $this->actingAs($this->rep)->post(route('company.crm.leads.communications', $this->lead), ['type' => 'pigeon'])
        ->assertSessionHasErrors(['type', 'summary']);
});

it('sends a deal WhatsApp through the connected number only when Meta accepts it (MOCKED)', function () {
    config(['services.meta_sandbox' => false]);
    Http::preventStrayRequests();
    $meta = (object) ['status' => 401];
    Http::fake(['graph.facebook.com/*' => fn () => $meta->status === 200
        ? Http::response(['messages' => [['id' => 'wamid.mocked']]])
        : Http::response(['error' => ['message' => 'Invalid OAuth access token.']], 401)]);
    $send = fn (User $by) => $this->actingAs($by)->post(route('company.crm.leads.whatsapp', $this->lead), ['message' => 'Hello']);

    $send($this->viewer)->assertForbidden();
    $send($this->rep)->assertSessionHasErrors('message');

    $account = new MarketingWhatsAppAccount(['organization_id' => $this->org->id, 'phone_number_id' => '100000000000001', 'waba_id' => '200000000000001', 'display_name' => 'Line', 'display_phone_number' => '+919876543210', 'status' => 'connected']);
    $account->access_token = 'mocked-token';
    $account->save();
    Http::assertNothingSent();

    $send($this->rep)->assertSessionHasErrors('message');
    expect(MarketingWhatsAppMessage::where('provider_message_id', 'wamid.mocked')->exists())->toBeFalse();

    $meta->status = 200;
    $send($this->rep)->assertSessionHasNoErrors();
    expect(MarketingWhatsAppMessage::where('provider_message_id', 'wamid.mocked')->count())->toBe(1);
});

it('lists clinic names for a settings manager only', function () {
    $clinic = Clinic::factory()->create(['name' => 'Zeta Gap Clinic']);

    $this->actingAs($this->nobody)->getJson(route('company.clinic-whatsapp.clinics'))->assertForbidden();

    $this->actingAs(User::factory()->masterAdmin()->create(['organization_id' => $this->org->id]))
        ->getJson(route('company.clinic-whatsapp.clinics', ['q' => 'Zeta']))
        ->assertOk()
        ->assertExactJson(['data' => [['id' => $clinic->id, 'name' => 'Zeta Gap Clinic']]]);
});

it('gives the conversation lead picker names and phone only, never CRM or money fields', function () {
    $marketer = grantMarketingPermissions(User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]), ['view-marketing']);
    Lead::factory()->create(['organization_id' => Organization::factory()->provider()->create()->id, 'company_name' => 'Gap Other Org']);

    $this->actingAs($this->nobody)->getJson(route('company.marketing.conversations.search-leads', ['q' => 'Gap']))->assertForbidden();

    $rows = $this->actingAs($marketer)->getJson(route('company.marketing.conversations.search-leads', ['q' => 'Gap']))->assertOk()->json('data');

    expect($rows)->toHaveCount(1)
        ->and(array_keys($rows[0]))->toEqualCanonicalizing(['id', 'company_name', 'contact_name', 'phone']);
});
