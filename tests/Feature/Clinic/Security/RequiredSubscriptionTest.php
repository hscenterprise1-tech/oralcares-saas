<?php

use App\Models\CompanySubscription;
use App\Services\Provisioning\EntitlementResolver;
use App\Services\WhatsApp\ClinicWhatsApp;
use Tests\Support\ReceptionFixture;

/**
 * A clinic created from the configured date must have a subscription, its own
 * or its account's. Older clinics are never cut off by it, and the backfill
 * that gives them one takes nothing away.
 */
beforeEach(function () {
    $this->f = ReceptionFixture::make('required-subscription');
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $this->requiredFrom = fn (int $days) => config(['security.subscriptions.required_from' => now()->addDays($days)->toDateString()]);
});

it('refuses a new clinic that has no subscription anywhere', function () {
    ($this->requiredFrom)(0);

    ($this->asOwner)()->get('/clinic/billing')->assertStatus(402)->assertSee('No subscription is set up for this clinic.');
    ($this->asOwner)()->getJson('/clinic/patients')->assertStatus(402);
    expect(app(ClinicWhatsApp::class)->inPlan($this->f->clinic))->toBeFalse();
});

it('does not touch a clinic created before the date', function () {
    ($this->requiredFrom)(1);

    ($this->asOwner)()->get('/clinic/billing')->assertOk();
});

it('does nothing until a date is configured', function () {
    config(['security.subscriptions.required_from' => null]);

    ($this->asOwner)()->get('/clinic/billing')->assertOk();
});

it('keeps a clinic added to an account that has a subscription', function () {
    ($this->requiredFrom)(0);
    CompanySubscription::factory()->create(['organization_id' => $this->f->clinic->organization_id, 'clinic_id' => null]);

    ($this->asOwner)()->get('/clinic/billing')->assertOk();
});

it('lets a new clinic with its own subscription work', function () {
    ($this->requiredFrom)(0);
    CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'company_plan_id' => null]);

    ($this->asOwner)()->get('/clinic/billing')->assertOk();
});

it('keeps WhatsApp and the front desk for a backfilled clinic', function () {
    $this->artisan('subscriptions:backfill-legacy', ['--apply' => true])->assertExitCode(0);

    $modules = app(EntitlementResolver::class)->forClinic($this->f->clinic)['modules'];
    expect($modules)->toContain('patients', 'appointments', 'billing', 'whatsapp');
    ($this->asOwner)()->get('/clinic/reception')->assertOk();
});

it('does not link an ended subscription, which would lock the clinic out', function () {
    $ended = CompanySubscription::factory()->create(['organization_id' => $this->f->clinic->organization_id, 'clinic_id' => null, 'ends_at' => now()->subMonth()]);

    $this->artisan('subscriptions:backfill-legacy', ['--apply' => true])->assertExitCode(0);

    expect($ended->fresh()->clinic_id)->toBeNull();
    ($this->asOwner)()->get('/clinic/billing')->assertOk();
});
