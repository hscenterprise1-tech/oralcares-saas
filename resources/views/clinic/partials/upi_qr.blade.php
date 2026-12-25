{{-- Scan-to-pay on a printed bill: only while money is still due and the clinic has set its UPI ID. The square is drawn by resources/js/upi-qr.ts. --}}
@php
    $upiId = app(\App\Services\Billing\BranchPayments::class)->upiForBill($bill, $clinic);
    $owed = in_array($bill->status, [\App\BillingStatus::Pending, \App\BillingStatus::PartiallyPaid], true) ? (float) $bill->outstanding_balance : 0.0;
@endphp
@if (filled($upiId) && $owed > 0)
    <div style="margin-top:14px;text-align:center;font-size:11px;break-inside:avoid">
        <div data-upi-qr="{{ \App\Support\UpiLink::to($upiId, (string) $clinic->branding_name, $owed) }}" style="line-height:0"></div>
        <div style="margin-top:4px"><strong>Scan to pay ₹{{ number_format($owed, 2) }}</strong></div>
        <div style="word-break:break-all">Any UPI app · {{ $upiId }}</div>
    </div>
    @vite('resources/js/upi-qr.ts')
@endif
