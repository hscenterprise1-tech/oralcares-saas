<?php

use App\Services\BillingService;
use Tests\Support\ReceptionFixture;

/**
 * The clinic's own colour on its printed bill.
 */
test('the colour the clinic picks is the colour its bill prints in', function () {
    $f = ReceptionFixture::make('print');
    $asOwner = fn () => $this->actingAs($f->owner)->withSession(withOwnerMode($f->session));
    $bill = app(BillingService::class)->createBill($f->clinic, $f->patient(), $f->branch, [['description' => 'Visit', 'quantity' => 1, 'unit_price' => 500]]);
    $settings = ['tax_mode' => 'none', 'tax_percent' => 0, 'payment_methods' => ['cash']];

    $asOwner()->put('/clinic/admin/settings/billing', [...$settings, 'print_colour' => 'violet'])->assertSessionHasNoErrors();
    $asOwner()->get(route('clinic.billing.bills.print', $bill, false))->assertOk()->assertSee('#6d28d9', false);

    $asOwner()->put('/clinic/admin/settings/billing', [...$settings, 'print_colour' => 'pink'])->assertSessionHasErrors('print_colour');
});
