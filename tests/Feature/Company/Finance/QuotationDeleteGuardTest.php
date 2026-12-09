<?php

declare(strict_types=1);

use App\Models\CommercialPayment;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\QuotationStatus;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * A quotation that has taken money is a financial record. Deleting it would orphan the payment,
 * the ledger row and the invoice, so the delete route refuses and nothing changes.
 */
beforeEach(function () {
    $this->provider = Organization::factory()->provider()->create();
    $this->admin = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::MasterAdmin]);
    $this->bill = CompanyQuotation::factory()->create([
        'organization_id' => $this->provider->id,
        'lead_id' => Lead::factory()->create(['organization_id' => $this->provider->id])->id,
        'status' => QuotationStatus::Approved,
        'subtotal' => 10000, 'discount' => 0, 'tax' => 1800, 'grand_total' => 11800,
    ]);
});

it('deletes a quotation that has taken no money', function () {
    $this->actingAs($this->admin)->delete(route('company.crm.quotations.destroy', $this->bill))->assertSessionHasNoErrors();

    expect(CompanyQuotation::withoutGlobalScopes()->find($this->bill->id))->toBeNull();
});

it('refuses to delete a quotation that has taken money and leaves every record in place', function () {
    $this->actingAs($this->admin)->post(route('company.finance.payments.store', $this->bill), ['amount' => 5000, 'gateway' => 'bank_transfer'])->assertSessionHasNoErrors();
    $payments = Payment::count();
    $ledger = CommercialPayment::count();

    $this->actingAs($this->admin)->delete(route('company.crm.quotations.destroy', $this->bill))->assertSessionHasErrors();

    expect(CompanyQuotation::withoutGlobalScopes()->find($this->bill->id))->not->toBeNull()
        ->and(Payment::count())->toBe($payments)
        ->and(CommercialPayment::count())->toBe($ledger);
});

it('refuses to delete a quotation whose payment was voided, because the record is still evidence', function () {
    $this->actingAs($this->admin)->post(route('company.finance.payments.store', $this->bill), ['amount' => 5000, 'gateway' => 'bank_transfer'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('company.finance.payments.void', Payment::sole()), ['reason' => 'Entered by mistake'])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->delete(route('company.crm.quotations.destroy', $this->bill))->assertSessionHasErrors();

    expect(CompanyQuotation::withoutGlobalScopes()->find($this->bill->id))->not->toBeNull();
});
