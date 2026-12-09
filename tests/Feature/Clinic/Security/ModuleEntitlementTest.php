<?php

use App\ClinicRole;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Services\BillingService;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/**
 * The plan decides which modules a clinic may open, whatever the person's
 * permissions allow, and the sidebar says the same thing the server does.
 */
beforeEach(function () {
    $this->f = ReceptionFixture::make('module-entitlement');
    $this->subscribe = function (array $modules, array $attributes = []): void {
        $plan = CompanyPlan::factory()->create();
        $plan->features()->sync(collect($modules)->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id));
        CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'company_plan_id' => $plan->id, ...$attributes]);
    };
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
});

dataset('patient module pages', ['/clinic/reception', '/clinic/queue', '/clinic/reception/intake', '/clinic/consultations', '/clinic/visits', '/clinic/patients', '/clinic/follow-ups']);
dataset('billing module pages', ['/clinic/billing', '/clinic/billing/summary', '/clinic/billing/reversals']);
dataset('core pages', ['/clinic/dashboard', '/clinic/reports', '/clinic/payroll', '/clinic/expenses', '/clinic/leave', '/clinic/admin/employees', '/clinic/admin/branches', '/clinic/admin/settings', '/clinic/whatsapp', '/clinic/support']);

it('refuses patient module pages to a plan without patients', function (string $url) {
    ($this->subscribe)(['billing']);

    ($this->asOwner)()->get($url)->assertForbidden();
    ($this->asOwner)()->getJson($url)->assertForbidden();
})->with('patient module pages');

it('refuses billing pages to a plan without billing', function (string $url) {
    ($this->subscribe)(['patients']);

    ($this->asOwner)()->get($url)->assertForbidden();
    ($this->asOwner)()->getJson($url)->assertForbidden();
})->with('billing module pages');

it('opens them to a plan that includes the module', function (string $url) {
    ($this->subscribe)(['appointments', 'patients', 'billing']);

    expect(($this->asOwner)()->get($url)->status())->toBeIn([200, 302]);
})->with(['/clinic/reception', '/clinic/queue', '/clinic/consultations', '/clinic/visits', '/clinic/billing']);

it('keeps the pages no module sells open to every plan', function (string $url) {
    ($this->subscribe)(['billing']);

    expect(($this->asOwner)()->get($url)->status())->toBeIn([200, 302]);
})->with('core pages');

it('closes every page once the subscription has ended', function (string $url) {
    ($this->subscribe)(['appointments', 'patients', 'billing', 'whatsapp'], ['ends_at' => now()->subDay()]);

    ($this->asOwner)()->get($url)->assertStatus(402);
    ($this->asOwner)()->getJson($url)->assertStatus(402);
})->with('core pages');

it('refuses writes as well as pages', function () {
    $bill = app(BillingService::class)->createBill($this->f->clinic, $this->f->patient(), $this->f->branch, [['description' => 'Filling', 'quantity' => 1, 'unit_price' => 500]]);
    ($this->subscribe)(['appointments']);

    ($this->asOwner)()->post('/clinic/queue/call-next')->assertForbidden();
    ($this->asOwner)()->post("/clinic/billing/bills/{$bill->id}/payments", ['method' => 'cash', 'amount' => 1])->assertForbidden();
    ($this->asOwner)()->put('/clinic/whatsapp', [])->assertForbidden();
    ($this->asOwner)()->post('/clinic/whatsapp/own-number', [])->assertForbidden();
});

it('puts the plan check on every route of a module', function () {
    $prefixes = [
        'patients' => ['clinic/reception', 'clinic/queue', 'clinic/front-desk', 'clinic/consultations', 'clinic/prescriptions', 'clinic/orders', 'clinic/visits', 'clinic/patients', 'clinic/treatments', 'clinic/follow-ups'],
        'billing' => ['clinic/billing'],
        'appointments' => ['clinic/appointments'],
    ];
    $missing = [];

    foreach (Route::getRoutes() as $route) {
        foreach ($prefixes as $module => $list) {
            foreach ($list as $prefix) {
                $mine = $route->uri() === $prefix || str_starts_with($route->uri(), "{$prefix}/");
                if ($mine && ! in_array("clinic_entitled:{$module}", $route->gatherMiddleware(), true)) {
                    $missing[] = "{$module}: {$route->uri()}";
                }
            }
        }
    }

    expect($missing)->toBe([]);
});

it('shows in the sidebar only what the server will open', function (array $modules, array $shown, array $hidden) {
    ($this->subscribe)($modules);

    ($this->asOwner)()->get('/clinic/dashboard')->assertOk()->assertInertia(function (Assert $page) use ($shown, $hidden) {
        $entries = collect($page->toArray()['props']['clinic']['navigation'])->keyBy('key');
        expect($entries->keys()->all())->toContain(...$shown);
        foreach ($hidden as $key) {
            expect($entries->has($key))->toBeFalse();
        }
        foreach ($entries->only(['appointments', 'patients', 'front_desk', 'billing', 'visits', 'follow_ups'])->where('available', true) as $entry) {
            expect(($this->asOwner)()->get($entry['href'])->status())->not->toBe(403);
        }
    });
})->with([
    'billing only' => [['billing'], ['billing'], ['patients', 'visits', 'follow_ups', 'appointments']],
    'patients only' => [['patients'], ['patients', 'visits'], ['billing', 'appointments']],
]);

it('still applies permissions when the plan includes the module', function () {
    ($this->subscribe)(['appointments', 'patients', 'billing']);
    [$receptionist, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);

    $this->actingAs($receptionist)->withSession($session)->get('/clinic/payroll')->assertForbidden();
    $this->actingAs($receptionist)->withSession($session)->get('/clinic/admin/branches')->assertForbidden();
    $this->actingAs($receptionist)->withSession($session)->get('/clinic/expenses')->assertForbidden();
});

it('leaves an older clinic with no subscription as it was', function (string $url) {
    expect(($this->asOwner)()->get($url)->status())->toBeIn([200, 302]);
})->with(['/clinic/reception', '/clinic/billing', '/clinic/consultations', '/clinic/dashboard']);
