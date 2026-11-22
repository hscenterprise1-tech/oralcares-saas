<?php

use App\Models\CommercialInvoice;
use App\Models\CompanyEmployee;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\QuotationStatus;
use App\Services\Core\NumberingEngine;
use App\Services\LeadWorkspaceService;
use App\Services\Numbering\CompanyInvoiceNumbers;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->provider = Organization::factory()->provider()->create(['state' => 'Maharashtra']);
    $this->rep = User::factory()->companyUser()->create(['organization_id' => $this->provider->id]);

    CompanyEmployee::create([
        'organization_id' => $this->provider->id,
        'user_id' => $this->rep->id,
        'employee_code' => 'EMP-NUM01',
        'employment_status' => 'active',
    ]);
});

function settleNumberedQuotation(): CompanyQuotation
{
    $lead = Lead::factory()->create(['organization_id' => test()->provider->id, 'state' => 'Maharashtra']);

    $quotation = app(LeadWorkspaceService::class)->createQuotation($lead, [], [
        ['title' => 'Plan', 'quantity' => 1, 'unit_price' => 1000, 'discount' => 0],
    ], test()->rep);

    $quotation->forceFill(['status' => QuotationStatus::Approved, 'approved_at' => now()])->save();

    Payment::create([
        'lead_id' => $lead->id,
        'company_quotation_id' => $quotation->id,
        'amount' => (float) $quotation->grand_total,
        'currency' => 'INR',
        'status' => 'successful',
        'gateway' => 'bank_transfer',
    ]);

    return $quotation;
}

it('numbers tax invoices consecutively within a financial year', function () {
    $first = settleNumberedQuotation();
    $second = settleNumberedQuotation();
    $third = settleNumberedQuotation();

    $numbers = CommercialInvoice::whereIn('company_quotation_id', [$first->id, $second->id, $third->id])
        ->orderBy('id')
        ->pluck('invoice_number')
        ->all();

    $code = substr((string) NumberingEngine::financialYearStart(now())->year, -2).substr((string) (NumberingEngine::financialYearStart(now())->year + 1), -2);

    expect($numbers)->toBe(["INV-{$code}-00001", "INV-{$code}-00002", "INV-{$code}-00003"]);
});

it('keeps an invoice number when the ledger runs again for the same quotation', function () {
    $quotation = settleNumberedQuotation();
    $number = CommercialInvoice::where('company_quotation_id', $quotation->id)->value('invoice_number');

    Payment::create([
        'lead_id' => $quotation->lead_id,
        'company_quotation_id' => $quotation->id,
        'amount' => 0,
        'currency' => 'INR',
        'status' => 'pending',
        'gateway' => 'bank_transfer',
    ]);

    $again = settleNumberedQuotation();

    expect(CommercialInvoice::where('company_quotation_id', $quotation->id)->value('invoice_number'))->toBe($number)
        ->and(CommercialInvoice::where('company_quotation_id', $again->id)->value('invoice_number'))->not->toBe($number);
});

it('restarts at 00001 in a new financial year and carries the year in the number', function () {
    $numbers = app(CompanyInvoiceNumbers::class);

    $this->travelTo(now()->setDate(2027, 2, 10));
    $february = $numbers->next($this->provider);
    $feb2 = $numbers->next($this->provider);

    $this->travelTo(now()->setDate(2027, 4, 2));
    $april = $numbers->next($this->provider);

    expect($february)->toBe('INV-2627-00001')
        ->and($feb2)->toBe('INV-2627-00002')
        ->and($april)->toBe('INV-2728-00001');
});
