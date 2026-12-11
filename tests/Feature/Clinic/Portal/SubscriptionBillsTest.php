<?php

use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

test('the owner sees their own bills with what was paid on each, and not another clinic\'s', function () {
    $f = ReceptionFixture::make('bills');
    $other = ReceptionFixture::make('other-bills');
    $bill = fn ($clinic, string $number, string $status = 'issued') => CommercialInvoice::query()->create([
        'clinic_id' => $clinic->id, 'invoice_number' => $number, 'status' => $status, 'amount' => 1000, 'final_amount' => 1180, 'issued_at' => now(), 'due_date' => now()->addDays(7),
    ]);
    $mine = $bill($f->clinic, 'INV-1');
    $bill($f->clinic, 'INV-DRAFT', 'draft');
    $bill($other->clinic, 'INV-OTHER');
    $pay = fn (string $type, float $amount) => CommercialPayment::create([
        'clinic_id' => $f->clinic->id, 'commercial_invoice_id' => $mine->id, 'payment_type' => $type,
        'amount' => $amount, 'payment_method' => 'upi', 'paid_at' => now(),
    ]);
    $pay('deal', 500);

    $this->actingAs($f->owner)->withSession($f->session)->get(route('clinic.subscription.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('bills', 1)
            ->where('bills.0.number', 'INV-1')
            ->where('bills.0.amount', 1180)
            ->where('bills.0.paid', 500)
            ->where('bills.0.payments.0.method', 'UPI'));
});
