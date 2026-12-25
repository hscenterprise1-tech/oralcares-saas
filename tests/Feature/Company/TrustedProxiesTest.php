<?php

declare(strict_types=1);

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Route;

/*
 * Behind a load balancer that ends TLS, the application must treat the request as https — and only when it has been told
 * which proxy to believe. Otherwise every link and redirect it builds is http and the browser blocks the page's assets.
 */
afterEach(function () {
    putenv('TRUSTED_PROXIES');
    unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
    TrustProxies::flushState();
});

/** Whether the app, started with this TRUSTED_PROXIES, sees a forwarded https request as secure. */
function sawHttps(?string $trusted): bool
{
    if ($trusted !== null) {
        putenv("TRUSTED_PROXIES={$trusted}");
        $_ENV['TRUSTED_PROXIES'] = $_SERVER['TRUSTED_PROXIES'] = $trusted;
    }

    test()->refreshApplication();

    Route::get('/proxy-probe', fn () => response()->json(['secure' => request()->isSecure(), 'url' => url('/x')]));

    $response = test()->get('/proxy-probe', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'portal.example.test'])
        ->assertOk()
        ->json();

    return $response['secure'] === true && str_starts_with($response['url'], 'https://');
}

it('believes no forwarded header when no proxy is named', function () {
    expect(sawHttps(null))->toBeFalse();
});

it('treats a forwarded https request as secure when the proxy is trusted', function () {
    expect(sawHttps('*'))->toBeTrue();
});

it('trusts a listed proxy address and not a request from anywhere else', function () {
    /* The test client calls from 127.0.0.1, so a list that names a different address must not be believed. */
    expect(sawHttps('203.0.113.7'))->toBeFalse();
    expect(sawHttps('127.0.0.1, 203.0.113.7'))->toBeTrue();
});
