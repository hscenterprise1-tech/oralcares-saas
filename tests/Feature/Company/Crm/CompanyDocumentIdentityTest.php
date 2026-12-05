<?php

use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyEmployee;
use App\Models\CompanyQuotation;
use App\Models\CompanyQuotationItem;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\QuotationStatus;
use App\Services\LeadWorkspaceService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * The paper the company sends out: one identity on every document, the facts a
 * reader needs at a glance, and nothing that was only meant for the sales team.
 *
 * dompdf compresses its content streams, so a PDF has to be inflated before its
 * text can be searched.
 */
function documentPdfText(string $bytes): string
{
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $bytes, $matches);

    $text = '';
    foreach ($matches[1] as $stream) {
        $inflated = @gzuncompress($stream);
        if ($inflated === false) {
            $inflated = @gzinflate($stream);
        }
        if ($inflated !== false) {
            $text .= $inflated;
        }
    }

    return $text;
}

beforeEach(function () {
    $this->seller = Organization::factory()->provider()->create([
        'name' => 'OralCares',
        'legal_name' => 'OralCares Technologies Private Limited',
        'address' => '402 Shivalik Hub, S.G. Highway',
        'city' => 'Ahmedabad',
        'state' => 'Gujarat',
        'gst' => '24AAACO0000A1Z5',
        'email' => 'billing@oralcares.test',
        'upi_id' => 'oralcares@examplebank',
    ]);

    $this->rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->seller->id,
    ]));

    $this->lead = Lead::factory()->create([
        'organization_id' => $this->seller->id,
        'company_name' => 'Apex Dental Care',
        'contact_name' => 'Dr Amit Patel',
        'state' => 'Karnataka',
        'gstin' => '29BBBBB1111B2Z6',
    ]);

    $employee = CompanyEmployee::create([
        'organization_id' => $this->seller->id,
        'user_id' => $this->rep->id,
        'employee_code' => 'EMP-IDENT',
        'employment_status' => 'active',
    ]);

    $this->quotation = CompanyQuotation::create([
        'organization_id' => $this->seller->id,
        'lead_id' => $this->lead->id,
        'prepared_by_id' => $employee->id,
        'quotation_number' => 'QT-'.now()->year.'-7001',
        'version' => 1,
        'status' => QuotationStatus::Approved,
        'approved_at' => now(),
        'valid_until' => now()->addDays(30),
        'subtotal' => 100000,
        'discount' => 0,
        'taxable_amount' => 100000,
        'gst_rate' => 18,
        'tax_type' => 'igst',
        'cgst_amount' => 0,
        'sgst_amount' => 0,
        'igst_amount' => 18000,
        'tax' => 18000,
        'grand_total' => 118000,
        'notes' => 'Internal: this customer will haggle, hold firm on the price.',
    ]);

    CompanyQuotationItem::create([
        'company_quotation_id' => $this->quotation->id,
        'title' => 'Enterprise Practice Suite',
        'quantity' => 1,
        'unit_price' => 100000,
        'discount' => 0,
        'total' => 100000,
    ]);
});

function documentPayment(float $amount, array $attributes = []): Payment
{
    return Payment::create($attributes + [
        'lead_id' => test()->quotation->lead_id,
        'company_quotation_id' => test()->quotation->id,
        'amount' => $amount,
        'currency' => 'INR',
        'status' => 'successful',
        'gateway' => 'bank_transfer',
    ]);
}

/* ───────────────────────────── one identity ────────────────────────────── */

it('puts the same company masthead on every document, with only what the profile holds', function () {
    app(LeadWorkspaceService::class)->issueProforma($this->quotation, $this->rep);
    $payment = documentPayment(118000);
    $quotation = $this->quotation->fresh();

    $pages = [
        route('company.crm.quotations.printable', $quotation) => 'QUOTATION',
        route('company.crm.quotations.proforma', $quotation) => 'PROFORMA INVOICE',
        route('company.crm.quotations.tax-invoice', $quotation) => 'TAX INVOICE',
        route('company.crm.quotations.payments.receipt', [$quotation, $payment]) => 'PAYMENT RECEIPT',
    ];

    foreach ($pages as $url => $name) {
        $html = $this->actingAs($this->rep)->get($url)->assertSuccessful()->getContent();

        expect($html)->toContain($name)
            ->and($html)->toContain('OralCares Technologies Private Limited')
            ->and($html)->toContain('402 Shivalik Hub, S.G. Highway, Ahmedabad, Gujarat')
            ->and($html)->toContain('GSTIN 24AAACO0000A1Z5')
            ->and($html)->toContain('billing@oralcares.test');
    }
});

it('prints nothing about the company that the profile does not hold', function () {
    $this->seller->update(['legal_name' => null, 'address' => null, 'city' => null, 'state' => null, 'gst' => null, 'email' => null]);

    $html = $this->actingAs($this->rep)
        ->get(route('company.crm.quotations.printable', $this->quotation))
        ->assertSuccessful()
        ->getContent();

    expect($html)->not->toContain('GSTIN 24')
        ->and($html)->not->toContain('Shivalik')
        ->and($html)->not->toContain('billing@oralcares.test')
        ->and($html)->not->toContain('N/A');
});

it('offers the PDF and a print button on the page, and neither inside the PDF itself', function () {
    $html = $this->actingAs($this->rep)
        ->get(route('company.crm.quotations.printable', $this->quotation))
        ->getContent();

    expect($html)->toContain('Download PDF')
        ->and($html)->toContain(route('company.crm.quotations.pdf', $this->quotation));

    $pdf = $this->actingAs($this->rep)
        ->get(route('company.crm.quotations.pdf', $this->quotation))
        ->getContent();

    expect(documentPdfText($pdf))->not->toContain('Download PDF')
        ->and(documentPdfText($pdf))->not->toContain('Print');
});

it('draws the rupee sign and the page count in the PDF', function () {
    $pdf = $this->actingAs($this->rep)
        ->get(route('company.crm.quotations.pdf', $this->quotation))
        ->getContent();

    /* The built-in font has no rupee sign; a font that has it must be embedded, or every amount prints a question mark. */
    expect($pdf)->toContain('DejaVuSans')
        ->and(documentPdfText($pdf))->toContain('Page 1 of 1')
        ->and(documentPdfText($pdf))->toContain($this->quotation->quotation_number);
});

it('repeats the footer and the page count on every page of a long quotation', function () {
    foreach (range(1, 30) as $line) {
        CompanyQuotationItem::create([
            'company_quotation_id' => $this->quotation->id,
            'title' => "Training day number {$line}",
            'description' => 'On-site training for the clinical and front-desk teams.',
            'quantity' => 1,
            'unit_price' => 1000,
            'discount' => 0,
            'total' => 1000,
        ]);
    }

    $text = documentPdfText($this->actingAs($this->rep)
        ->get(route('company.crm.quotations.pdf', $this->quotation))
        ->getContent());

    preg_match('/Page 1 of (\d+)/', $text, $count);
    $pages = (int) ($count[1] ?? 0);

    expect($pages)->toBeGreaterThan(1)
        ->and(substr_count($text, 'This quotation is confidential'))->toBe($pages);
});

it('prints a customer name in a script the built-in font cannot draw without failing', function () {
    $this->lead->update(['company_name' => 'દંત ચિકિત્સા Dental Clinic ₹']);

    $response = $this->actingAs($this->rep)->get(route('company.crm.quotations.pdf', $this->quotation));

    $response->assertSuccessful();
    expect($response->getContent())->toStartWith('%PDF');
});

/* ───────────────────────── what each document says ─────────────────────── */

it('keeps the rep\'s internal notes off the quotation the customer receives', function () {
    $html = $this->actingAs($this->rep)
        ->get(route('company.crm.quotations.printable', $this->quotation))
        ->getContent();

    $pdf = $this->actingAs($this->rep)
        ->get(route('company.crm.quotations.pdf', $this->quotation))
        ->getContent();

    expect($html)->not->toContain('hold firm on the price')
        ->and(documentPdfText($pdf))->not->toContain('hold firm on the price');
});

it('writes the amount in words on the quotation, the invoice and the receipt', function () {
    $payment = documentPayment(118000);
    $quotation = $this->quotation->fresh();

    foreach ([
        route('company.crm.quotations.printable', $quotation),
        route('company.crm.quotations.tax-invoice', $quotation),
        route('company.crm.quotations.payments.receipt', [$quotation, $payment]),
    ] as $url) {
        expect($this->actingAs($this->rep)->get($url)->getContent())->toContain('Rupees One Lakh Eighteen Thousand Only');
    }
});

it('tells the customer where a quotation stands, not the rep\'s internal status', function () {
    $this->quotation->update(['status' => QuotationStatus::Sent, 'approved_at' => null]);

    $html = $this->actingAs($this->rep)
        ->get(route('company.crm.quotations.printable', $this->quotation))
        ->getContent();

    expect($html)->toContain('Valid till '.now()->addDays(30)->format('d M Y'));

    $this->quotation->update(['status' => QuotationStatus::Draft]);
    expect($this->actingAs($this->rep)->get(route('company.crm.quotations.printable', $this->quotation))->getContent())
        ->toContain('Draft - not sent yet');

    $this->quotation->update(['status' => QuotationStatus::Sent, 'valid_until' => now()->subDay()]);
    expect($this->actingAs($this->rep)->get(route('company.crm.quotations.printable', $this->quotation))->getContent())
        ->toContain('Expired '.now()->subDay()->format('d M Y'));
});

it('shows a part payment receipt what is still to pay', function () {
    $first = documentPayment(50000);
    documentPayment(30000);

    $html = $this->actingAs($this->rep)
        ->get(route('company.crm.quotations.payments.receipt', [$this->quotation->fresh(), $first]))
        ->assertSuccessful()
        ->getContent();

    /* The first receipt is read as of its own payment: the second one came later. */
    expect($html)->toContain('Balance still to pay')
        ->and($html)->toContain('68,000.00')
        ->and($html)->toContain('50,000.00');
});

it('asks for the balance on a proforma once part of the quotation is paid', function () {
    documentPayment(50000);
    app(LeadWorkspaceService::class)->issueProforma($this->quotation->fresh(), $this->rep);

    $html = $this->actingAs($this->rep)
        ->get(route('company.crm.quotations.proforma', $this->quotation->fresh()))
        ->assertSuccessful()
        ->getContent();

    expect($html)->toContain('Received so far')
        ->and($html)->toContain('Balance due')
        ->and($html)->toContain('68,000.00')
        ->and($html)->toContain('Not a tax invoice');
});

it('lists every payment, refund and credit note on the tax invoice', function () {
    $payment = documentPayment(118000, ['transaction_id' => 'UTR-IDENT-1']);
    $invoice = CommercialInvoice::where('company_quotation_id', $this->quotation->id)->firstOrFail();

    CommercialPayment::create([
        'commercial_invoice_id' => $invoice->id,
        'amount' => 5000,
        'payment_method' => 'credit_note',
        'payment_type' => CommercialPayment::TYPE_CREDIT_NOTE,
        'document_number' => 'CN-IDENT-0001',
        'reason' => 'One user removed after billing',
        'paid_at' => now(),
    ]);

    $html = $this->actingAs($this->rep)
        ->get(route('company.crm.quotations.tax-invoice', $this->quotation->fresh()))
        ->assertSuccessful()
        ->getContent();

    expect($html)->toContain('Payments received')
        ->and($html)->toContain($payment->ledgerEntry()->first()->receipt_number)
        ->and($html)->toContain('UTR-IDENT-1')
        ->and($html)->toContain('Refunds and credit notes')
        ->and($html)->toContain('CN-IDENT-0001')
        ->and($html)->toContain('One user removed after billing');
});

it('says the customer\'s state once when there is no GSTIN to put beside it', function () {
    $this->lead->update(['gstin' => null]);
    documentPayment(118000);

    $html = $this->actingAs($this->rep)
        ->get(route('company.crm.quotations.tax-invoice', $this->quotation->fresh()))
        ->assertSuccessful()
        ->getContent();

    expect($html)->toContain('Karnataka')
        ->and($html)->not->toContain('<div class="party-line">Karnataka</div>');
});

it('starts each numbered term on its own line', function () {
    $this->quotation->update(['terms' => '1. Proposal valid for 30 days. 2. 100% advance payment required.']);

    $html = $this->actingAs($this->rep)
        ->get(route('company.crm.quotations.printable', $this->quotation))
        ->assertSuccessful()
        ->getContent();

    expect($html)->toContain("30 days.<br />\n2. 100% advance");
});

it('keeps payment instructions off an invoice that is already paid', function () {
    documentPayment(118000);

    $html = $this->actingAs($this->rep)
        ->get(route('company.crm.quotations.tax-invoice', $this->quotation->fresh()))
        ->getContent();

    expect($html)->not->toContain('Payment Instructions');
});
