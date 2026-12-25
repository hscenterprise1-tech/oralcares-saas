<?php

use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/**
 * The clinic's own UPI ID: set in billing settings and given to the payment
 * screens, which draw the QR code from it.
 */
beforeEach(function () {
    $this->f = ReceptionFixture::make('upi-clinic');
    // Changing where patients pay is a step-up action: the owner has confirmed their password.
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
    $this->save = fn (array $changes) => ($this->asOwner)()->put(route('admin.settings.billing'), [
        'tax_mode' => 'none', 'tax_percent' => 0, 'payment_methods' => ['cash', 'upi'], ...$changes,
    ]);
});

test('the clinic saves its UPI ID and the payment screens receive it', function () {
    ($this->save)(['upi_id' => 'smilestudio@okaxis'])->assertSessionHasNoErrors();

    ($this->asOwner)()->get(route('clinic.billing.index'))
        ->assertInertia(fn (Assert $page) => $page->where('clinic.upi_id', 'smilestudio@okaxis'));
});

test('saving other billing settings keeps the UPI ID', function () {
    ($this->save)(['upi_id' => 'smilestudio@okaxis']);

    ($this->save)(['receipt_footer' => 'Get well soon.'])->assertSessionHasNoErrors();

    expect($this->f->clinic->fresh()->billing_config['upi_id'])->toBe('smilestudio@okaxis');
});

test('something that is not a UPI ID is refused', function (string $typed) {
    ($this->save)(['upi_id' => $typed])->assertSessionHasErrors('upi_id');

    expect($this->f->clinic->fresh()->billing_config['upi_id'] ?? null)->toBeNull();
})->with(['a phone number' => '9876543210', 'words' => 'not a upi id', 'a link' => 'upi://pay?pa=a@b']);
