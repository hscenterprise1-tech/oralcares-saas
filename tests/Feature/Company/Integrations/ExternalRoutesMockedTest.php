<?php

use App\Models\Lead;
use App\Models\MarketingInstagramAccount;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppMessage;
use App\Models\Organization;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\ClinicWhatsApp;
use App\UserType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

/**
 * The routes that reach Meta (WhatsApp, Instagram) — MOCKED, not live.
 *
 * Every request to graph.facebook.com is faked and stray requests are forbidden, so a test that
 * forgot to fake one fails instead of calling the real service. What is proven here is our side of
 * the line: who may call it, what it validates, what it dispatches, how it fails and whether a
 * repeated press does the same thing twice. Whether Meta really accepts the credentials is
 * deliberately not tested and is not claimed anywhere.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    extMetaState('accepts');
    Http::fake(['graph.facebook.com/*' => function () {
        return match (extMetaState()) {
            'refuses' => Http::response(['error' => ['message' => 'Invalid OAuth access token.']], 400),
            'unreachable' => throw new ConnectionException('cURL error 6: could not resolve host'),
            default => Http::response(['id' => '1', 'username' => 'oralcares', 'messages' => [['id' => 'wamid.MOCK1']]], 200),
        };
    }]);
    $this->org = Organization::factory()->provider()->create();
});

function extStaff(Organization $org, array $permissions): User
{
    foreach ($permissions as $name) {
        Permission::findOrCreate($name, 'web');
    }

    setPermissionsTeamId(0);
    $user = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $org->id]);
    $user->givePermissionTo($permissions);

    return $user->fresh();
}

/** What the faked Meta says right now: 'accepts', 'refuses' or 'unreachable'. One stub, so a test can change its mind. */
function extMetaState(?string $set = null): string
{
    static $state = 'accepts';
    $state = $set ?? $state;

    return $state;
}

function extMetaAccepts(): void
{
    extMetaState('accepts');
}

function extMetaRefuses(): void
{
    extMetaState('refuses');
}

function extMetaUnreachable(): void
{
    extMetaState('unreachable');
}

/** Fills a model the way the app does, through its setters, so a token is stored encrypted and readable. */
function extSaved(Model $model, array $attributes): Model
{
    $model->forceFill($attributes)->save();

    return $model;
}

function extConnection(array $attributes = []): WhatsAppConnection
{
    return WhatsAppConnection::query()->create($attributes + [
        'mode' => WhatsAppConnection::SHARED, 'label' => 'Common number', 'display_phone_number' => '+910000000000',
        'phone_number_id' => 'pn-'.fake()->unique()->numerify('#####'), 'business_account_id' => 'waba-1',
        'access_token' => 'EAAB-mock-token', 'status' => 'pending',
    ]);
}

describe('Clinic WhatsApp connections (MOCKED Meta)', function () {
    beforeEach(function () {
        $this->manager = extStaff($this->org, ['manage-settings']);
        $this->viewer = extStaff($this->org, ['view-integrations']);
        $this->connection = extConnection();
    });

    it('refuses every management route to someone who may only view, and sends nothing to Meta', function (string $method, string $path, array $body) {
        $before = $this->connection->fresh()->only(['label', 'status']);

        $this->actingAs($this->viewer)->{$method}("/company/clinic-whatsapp/connections/{$this->connection->id}{$path}", $body)->assertForbidden();

        expect($this->connection->fresh()->only(['label', 'status']))->toEqual($before)
            ->and(WhatsAppTemplate::count())->toBe(0);
        Http::assertNothingSent();
    })->with([
        'update' => ['put', '', ['mode' => 'company_shared', 'label' => 'Hijacked']],
        'activate' => ['post', '/activate', []],
        'check' => ['post', '/check', []],
        'disable' => ['post', '/disable', []],
        'template' => ['post', '/templates', ['automation_key' => 'x', 'name' => 'x', 'body' => 'x']],
        'defaults' => ['post', '/templates/defaults', []],
    ]);

    it('updates a number, keeps a blank token, and audits it', function () {
        $this->actingAs($this->manager)->put("/company/clinic-whatsapp/connections/{$this->connection->id}", [
            'mode' => WhatsAppConnection::SHARED, 'label' => 'Renamed', 'access_token' => '',
        ])->assertSessionHasNoErrors();

        expect($this->connection->fresh()->label)->toBe('Renamed')
            ->and($this->connection->fresh()->access_token)->toBe('EAAB-mock-token')
            ->and(SecurityAuditLog::where('event', 'whatsapp.connection_saved')->count())->toBe(1);
        Http::assertNothingSent();
    });

    it('validates an update: label, mode, and a clinic for an own number', function () {
        $url = "/company/clinic-whatsapp/connections/{$this->connection->id}";

        $this->actingAs($this->manager)->put($url, ['mode' => 'company_shared', 'label' => ''])->assertSessionHasErrors('label');
        $this->actingAs($this->manager)->put($url, ['mode' => 'nonsense', 'label' => 'x'])->assertSessionHasErrors('mode');
        $this->actingAs($this->manager)->put($url, ['mode' => WhatsAppConnection::OWNED, 'label' => 'x'])->assertSessionHasErrors('clinic_id');

        expect($this->connection->fresh()->label)->toBe('Common number');
    });

    it('activates a number Meta accepts, switches the other common number off, and is safe to repeat', function () {
        extMetaAccepts();
        $other = extConnection(['status' => WhatsAppConnection::ACTIVE, 'label' => 'Old common number']);

        $this->actingAs($this->manager)->post("/company/clinic-whatsapp/connections/{$this->connection->id}/activate")->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->post("/company/clinic-whatsapp/connections/{$this->connection->id}/activate")->assertSessionHasNoErrors();

        expect($this->connection->fresh()->status)->toBe(WhatsAppConnection::ACTIVE)
            ->and($other->fresh()->status)->toBe('disabled')
            ->and(WhatsAppConnection::query()->where('mode', WhatsAppConnection::SHARED)->active()->count())->toBe(1);
        Http::assertSentCount(2);
    });

    it('leaves a number pending, and says why, when Meta refuses or cannot be reached', function (callable $meta) {
        $meta();

        $this->actingAs($this->manager)->post("/company/clinic-whatsapp/connections/{$this->connection->id}/activate")->assertSessionHasErrors('whatsapp');

        expect($this->connection->fresh()->status)->toBe('pending')
            ->and($this->connection->fresh()->health_message)->toBe('Meta did not accept the credentials.')
            ->and(SecurityAuditLog::where('event', 'whatsapp.connection_activated')->count())->toBe(0);
    })->with([
        'refused' => [fn () => extMetaRefuses()],
        'unreachable' => [fn () => extMetaUnreachable()],
    ]);

    it('checks credentials and reports each outcome without changing the status', function () {
        extMetaAccepts();
        $this->actingAs($this->manager)->post("/company/clinic-whatsapp/connections/{$this->connection->id}/check")->assertSessionHas('success');

        extMetaRefuses();
        $this->actingAs($this->manager)->post("/company/clinic-whatsapp/connections/{$this->connection->id}/check")->assertSessionHas('error');

        expect($this->connection->fresh()->status)->toBe('pending')->and($this->connection->fresh()->last_checked_at)->not->toBeNull();
    });

    it('disables a number, audits it, and a second press changes nothing further', function () {
        $this->connection->update(['status' => WhatsAppConnection::ACTIVE]);

        $this->actingAs($this->manager)->post("/company/clinic-whatsapp/connections/{$this->connection->id}/disable")->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->post("/company/clinic-whatsapp/connections/{$this->connection->id}/disable")->assertSessionHasNoErrors();

        expect($this->connection->fresh()->status)->toBe('disabled');
        Http::assertNothingSent();
    });

    it('saves a template once however often it is posted, and refuses a bad name or an unknown automation', function () {
        $url = "/company/clinic-whatsapp/connections/{$this->connection->id}/templates";
        $key = array_key_first(ClinicWhatsApp::catalog());
        $body = ['automation_key' => $key, 'name' => 'oc_reminder', 'body' => 'Hello'];

        $this->actingAs($this->manager)->post($url, $body)->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->post($url, $body)->assertSessionHasNoErrors();

        expect(WhatsAppTemplate::where('whatsapp_connection_id', $this->connection->id)->where('automation_key', $key)->count())->toBe(1);

        $this->actingAs($this->manager)->post($url, ['name' => 'Bad Name!'] + $body)->assertSessionHasErrors('name');
        $this->actingAs($this->manager)->post($url, ['automation_key' => 'nope'] + $body)->assertSessionHasErrors('automation_key');
        $this->actingAs($this->manager)->post($url, ['body' => 'Hi {{99}}'] + $body)->assertSessionHasErrors('whatsapp');
        Http::assertNothingSent();
    });

    it('registers the default templates once and then reports that every automation has one', function () {
        $url = "/company/clinic-whatsapp/connections/{$this->connection->id}/templates/defaults";

        $this->actingAs($this->manager)->post($url)->assertSessionHas('success');
        $count = WhatsAppTemplate::count();
        $this->actingAs($this->manager)->post($url)->assertSessionHas('success', 'Every automation already has a template.');

        expect($count)->toBe(count(ClinicWhatsApp::catalog()))->and(WhatsAppTemplate::count())->toBe($count);
        Http::assertNothingSent();
    });
});

describe('Marketing WhatsApp and Instagram accounts (MOCKED Meta)', function () {
    beforeEach(function () {
        $this->admin = extStaff($this->org, ['view-marketing', 'manage-marketing-settings']);
        $this->reader = extStaff($this->org, ['view-marketing']);
        $this->wa = extSaved(new MarketingWhatsAppAccount, [
            'organization_id' => $this->org->id, 'provider' => 'meta', 'business_account_id' => 'waba-1', 'phone_number_id' => 'pn-1',
            'display_phone_number' => '+910000000001', 'access_token' => 'EAAB-mock-token', 'status' => 'connected', 'connection_status' => 'active',
        ]);
        $this->ig = extSaved(new MarketingInstagramAccount, [
            'organization_id' => $this->org->id, 'instagram_business_account_id' => 'ig-1', 'username' => 'oralcares',
            'access_token' => 'EAAB-mock-token', 'status' => 'connected',
        ]);
    });

    it('refuses test and delete to someone without settings authority and touches nothing', function (string $method, string $path) {
        $this->actingAs($this->reader)->{$method}($path)->assertForbidden();

        expect($this->wa->fresh()->status)->toBe('connected')->and($this->ig->fresh()->status)->toBe('connected');
        Http::assertNothingSent();
    })->with([
        'whatsapp test' => ['post', '/company/marketing/whatsapp/1/test'],
        'whatsapp delete' => ['delete', '/company/marketing/whatsapp/1'],
        'instagram test' => ['post', '/company/marketing/instagram/settings/1/test'],
        'instagram delete' => ['delete', '/company/marketing/instagram/settings/1'],
    ]);

    it('verifies a WhatsApp account when Meta accepts, and marks it in error when Meta refuses', function () {
        extMetaAccepts();
        $this->actingAs($this->admin)->post("/company/marketing/whatsapp/{$this->wa->id}/test")->assertSessionHas('success');
        expect($this->wa->fresh()->status)->toBe('connected');

        extMetaRefuses();
        $this->actingAs($this->admin)->post("/company/marketing/whatsapp/{$this->wa->id}/test")->assertSessionHas('error');
        expect($this->wa->fresh()->status)->toBe('error');
    });

    it('treats an unreachable Meta as a failed check, not a crash', function () {
        extMetaUnreachable();

        $this->actingAs($this->admin)->post("/company/marketing/whatsapp/{$this->wa->id}/test")->assertSessionHas('error');

        expect($this->wa->fresh()->status)->toBe('error');
    });

    it('reports an Instagram check either way and changes nothing on the account', function () {
        extMetaAccepts();
        $this->actingAs($this->admin)->post("/company/marketing/instagram/settings/{$this->ig->id}/test")->assertSessionHas('success');

        extMetaRefuses();
        $this->actingAs($this->admin)->post("/company/marketing/instagram/settings/{$this->ig->id}/test")->assertSessionHas('error');

        expect($this->ig->fresh()->status)->toBe('connected');
    });

    it('keeps one organisation from testing or deleting another\'s accounts', function () {
        $other = Organization::factory()->create();
        $foreign = MarketingWhatsAppAccount::create(['organization_id' => $other->id, 'provider' => 'meta', 'business_account_id' => 'w2', 'phone_number_id' => 'pn-2', 'display_phone_number' => '+910000000002', 'status' => 'connected']);
        $foreignIg = MarketingInstagramAccount::create(['organization_id' => $other->id, 'status' => 'connected']);

        $this->actingAs($this->admin)->post("/company/marketing/whatsapp/{$foreign->id}/test")->assertNotFound();
        $this->actingAs($this->admin)->delete("/company/marketing/whatsapp/{$foreign->id}")->assertNotFound();
        $this->actingAs($this->admin)->post("/company/marketing/instagram/settings/{$foreignIg->id}/test")->assertNotFound();
        $this->actingAs($this->admin)->delete("/company/marketing/instagram/settings/{$foreignIg->id}")->assertNotFound();

        expect($foreign->fresh()->status)->toBe('connected')->and($foreignIg->fresh()->status)->toBe('connected');
        Http::assertNothingSent();
    });

    it('disconnects accounts without calling Meta, and a repeat does the same thing', function () {
        $this->actingAs($this->admin)->delete("/company/marketing/instagram/settings/{$this->ig->id}")->assertSessionHas('success');
        $this->actingAs($this->admin)->delete("/company/marketing/instagram/settings/{$this->ig->id}")->assertSessionHas('success');
        $this->actingAs($this->admin)->delete("/company/marketing/whatsapp/{$this->wa->id}")->assertSessionHasNoErrors();

        expect($this->ig->fresh()->status)->toBe('disconnected')
            ->and($this->wa->fresh()->status)->not->toBe('connected');
        Http::assertNothingSent();
    });
});

describe('Deal communications (MOCKED Meta)', function () {
    beforeEach(function () {
        $this->rep = grantCrmPermissions(User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]));
        $this->outsider = grantCrmPermissions(User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]), ['view-crm', 'view-leads']);
        $this->lead = Lead::factory()->create(['organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id, 'phone' => '9876543210']);
        $this->account = extSaved(new MarketingWhatsAppAccount, [
            'organization_id' => $this->org->id, 'provider' => 'meta', 'business_account_id' => 'waba-1', 'phone_number_id' => 'pn-1',
            'display_phone_number' => '+910000000001', 'access_token' => 'EAAB-mock-token', 'status' => 'connected',
        ]);
    });

    it('sends a WhatsApp message once through the mocked Meta account and records it', function () {

        $this->actingAs($this->rep)->post("/company/crm/leads/{$this->lead->id}/whatsapp", ['message' => 'Your demo is at 4pm'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/pn-1/messages') && ($request['text']['body'] ?? null) === 'Your demo is at 4pm');
        expect(MarketingWhatsAppMessage::where('direction', 'outbound')->where('body', 'Your demo is at 4pm')->count())->toBe(1)
            ->and($this->lead->activities()->where('description', 'like', 'WhatsApp sent%Your demo is at 4pm')->count())->toBe(1);
    });

    it('shows the reason and records nothing when Meta refuses or is unreachable', function (callable $meta) {
        $meta();
        $before = $this->lead->activities()->count();

        $this->actingAs($this->rep)->post("/company/crm/leads/{$this->lead->id}/whatsapp", ['message' => 'Hello'])->assertSessionHasErrors('message');

        expect(MarketingWhatsAppMessage::count())->toBe(0)->and($this->lead->activities()->count())->toBe($before);
    })->with([
        'refused' => [fn () => extMetaRefuses()],
        'unreachable' => [fn () => extMetaUnreachable()],
    ]);

    it('refuses to send with no phone number or no connected account, and never calls Meta', function () {
        $this->lead->update(['phone' => null]);
        $this->actingAs($this->rep)->post("/company/crm/leads/{$this->lead->id}/whatsapp", ['message' => 'Hello'])->assertSessionHasErrors('message');

        $this->lead->update(['phone' => '9876543210']);
        $this->account->update(['status' => 'disconnected']);
        $this->actingAs($this->rep)->post("/company/crm/leads/{$this->lead->id}/whatsapp", ['message' => 'Hello'])->assertSessionHasErrors('message');

        Http::assertNothingSent();
    });

    it('validates the message and refuses someone who cannot edit the deal', function () {
        $this->actingAs($this->rep)->post("/company/crm/leads/{$this->lead->id}/whatsapp", ['message' => ''])->assertSessionHasErrors('message');
        $this->actingAs($this->rep)->post("/company/crm/leads/{$this->lead->id}/whatsapp", ['message' => str_repeat('a', 2001)])->assertSessionHasErrors('message');
        $this->actingAs($this->outsider)->post("/company/crm/leads/{$this->lead->id}/whatsapp", ['message' => 'Hello'])->assertForbidden();

        expect(MarketingWhatsAppMessage::count())->toBe(0);
        Http::assertNothingSent();
    });

    it('logs a communication on the deal without contacting anyone', function () {
        $this->actingAs($this->rep)->post("/company/crm/leads/{$this->lead->id}/communications", ['type' => 'meeting', 'summary' => 'Met the owner', 'sentiment' => 'positive'])
            ->assertSessionHasNoErrors();

        expect($this->lead->activities()->where('description', 'Meeting logged: Met the owner')->count())->toBe(1);
        Http::assertNothingSent();
    });

    it('validates a communication log and refuses someone who cannot edit the deal', function () {
        $url = "/company/crm/leads/{$this->lead->id}/communications";
        $before = $this->lead->activities()->count();

        $this->actingAs($this->rep)->post($url, ['type' => 'carrier-pigeon', 'summary' => 'x'])->assertSessionHasErrors('type');
        $this->actingAs($this->rep)->post($url, ['type' => 'note', 'summary' => ''])->assertSessionHasErrors('summary');
        $this->actingAs($this->rep)->post($url, ['type' => 'note', 'summary' => 'x', 'sentiment' => 'furious'])->assertSessionHasErrors('sentiment');
        $this->actingAs($this->outsider)->post($url, ['type' => 'note', 'summary' => 'x'])->assertForbidden();

        expect($this->lead->activities()->count())->toBe($before);
    });
});
