@php($quotation = $invoice->quotation)
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Credit Note {{ $note->document_number }} - OralCares</title>
    @include('crm.partials.document_styles')
</head>
<body>
    <div class="doc-print-bar doc-no-print">
        <button class="doc-print-button" onclick="window.print()">Print Credit Note</button>
    </div>

    <div class="doc-page">
        @include('crm.partials.document_header', [
            'seller' => $seller,
            'docType' => 'CREDIT NOTE',
            'metaLines' => array_filter([
                '<strong>#</strong> '.$note->document_number,
                'Issued: '.($note->paid_at?->format('d M Y') ?? '-'),
                'Against tax invoice: '.$invoice->invoice_number,
            ]),
        ])

        <div class="doc-body">
            @include('crm.partials.document_parties', [
                'leftEyebrow' => 'Credited To',
                'leftTitle' => $quotation?->lead->company_name ?? 'Client Organization',
                'leftLines' => array_filter([
                    $invoice->buyer_gstin ? 'GSTIN: '.$invoice->buyer_gstin : null,
                    $invoice->buyer_state ? 'State: '.$invoice->buyer_state : null,
                ]),
                'rightEyebrow' => 'Reason',
                'rightTitle' => 'Correction of '.$invoice->invoice_number,
                'rightLines' => array_filter([$note->reason]),
            ])

            {{--
                The credited amount is gross, so the tax inside it is worked out
                from the rate on the invoice it corrects, not recomputed from
                today's configuration.
            --}}
            @include('crm.partials.document_totals', [
                'subtotal' => $taxable,
                'discount' => 0.0,
                'discountLabel' => 'Discount',
                'hasGst' => (bool) $invoice->tax_type,
                'gstType' => $invoice->tax_type,
                'gstRate' => (float) $invoice->gst_rate,
                'cgst' => $cgst,
                'sgst' => $sgst,
                'igst' => $igst,
                'taxableAmount' => $taxable,
                'flatTax' => $tax,
                'grandTotal' => (float) $note->amount,
                'grandTotalLabel' => 'Total credited',
            ])
        </div>

        @include('crm.partials.document_footer', [
            'seller' => $seller,
            'tagline' => 'Credit Note — GSTIN '.($invoice->seller_gstin ?? 'N/A'),
        ])
    </div>
</body>
</html>
