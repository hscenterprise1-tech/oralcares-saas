<?php

use App\Models\MarketingInstagramAccount;
use App\Models\MarketingWhatsAppAccount;
use App\Services\Marketing\Providers\MetaInstagramProvider;
use App\Services\Marketing\Providers\MetaWhatsAppProvider;
use Illuminate\Support\Facades\Http;

/**
 * The sandbox answers "sent" and "connected" without asking Meta, so it must be impossible on a
 * real deployment, whatever the token says and however the switch is set.
 */
function sandboxWhatsApp(?string $token = 'test_token_sandbox'): MarketingWhatsAppAccount
{
    $account = new MarketingWhatsAppAccount(['phone_number_id' => '100000000000001', 'waba_id' => '200000000000001']);

    if ($token !== null) {
        $account->access_token = $token;
    }

    return $account;
}

function sandboxInstagram(): MarketingInstagramAccount
{
    $account = new MarketingInstagramAccount(['instagram_business_account_id' => '300000000000001']);
    $account->access_token = 'test_token_sandbox';

    return $account;
}

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token.']], 401)]);
});

dataset('deployments that must reach Meta', [
    'production with the switch on' => ['production', true],
    'staging with the switch on' => ['staging', true],
    'local with the switch off' => ['local', false],
    'testing with the switch off' => ['testing', false],
]);

it('rejects a sandbox token and asks Meta instead', function (string $environment, bool $switch) {
    app()->detectEnvironment(fn () => $environment);
    config(['services.meta_sandbox' => $switch]);
    $whatsApp = app(MetaWhatsAppProvider::class);
    $instagram = app(MetaInstagramProvider::class);

    expect($whatsApp->testConnection(sandboxWhatsApp()))->toBeFalse()
        ->and($whatsApp->sendMessage(sandboxWhatsApp(), '919800000000', 'Hello')['success'])->toBeFalse()
        ->and($whatsApp->sendTemplateMessage(sandboxWhatsApp(), '919800000000', 'welcome', 'en')['success'])->toBeFalse()
        ->and($whatsApp->fetchHealth(sandboxWhatsApp()))->toBeNull()
        ->and($whatsApp->getTemplates(sandboxWhatsApp()))->toBe([])
        ->and($whatsApp->deleteTemplate(sandboxWhatsApp(), 'welcome'))->toBeFalse()
        ->and($instagram->testConnection(sandboxInstagram()))->toBeFalse()
        ->and($instagram->publish(sandboxInstagram(), 'https://example.test/a.png', 'Caption')['success'])->toBeFalse();

    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://graph.facebook.com/'));
})->with('deployments that must reach Meta');

it('never reports success for a number with no token outside the sandbox', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['services.meta_sandbox' => true]);
    $provider = app(MetaWhatsAppProvider::class);
    $account = sandboxWhatsApp(null);

    expect($provider->sendMessage($account, '919800000000', 'Hello')['success'])->toBeFalse()
        ->and($provider->sendTemplateMessage($account, '919800000000', 'welcome', 'en')['success'])->toBeFalse()
        ->and($provider->testConnection($account))->toBeFalse()
        ->and(fn () => $provider->createTemplate($account, ['name' => 'a', 'language' => 'en', 'category' => 'marketing', 'body' => 'Hi']))
        ->toThrow(RuntimeException::class);

    Http::assertNothingSent();
});

it('answers for itself only in a development or test environment with the switch on', function (string $environment) {
    app()->detectEnvironment(fn () => $environment);
    config(['services.meta_sandbox' => true]);

    expect(app(MetaWhatsAppProvider::class)->testConnection(sandboxWhatsApp()))->toBeTrue()
        ->and(app(MetaInstagramProvider::class)->testConnection(sandboxInstagram()))->toBeTrue();

    Http::assertNothingSent();
})->with(['local', 'testing']);
