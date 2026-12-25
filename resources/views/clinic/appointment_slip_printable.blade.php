@php
    /** The slip the desk hands a patient for their next booked visit. No clinical detail. */
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Appointment slip · {{ $patient->full_name }}</title>
    <style>
        @page { margin: 8mm; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; color: #101828; font-size: 12px; line-height: 1.5; margin: 0; background: #f2f4f7; }
        .slip { background: #fff; max-width: 105mm; margin: 16px auto; padding: 18px 20px; border: 1px solid #d0d5dd; border-radius: 10px; }
        .bar { text-align: center; padding: 12px; }
        .bar button { font: 600 13px Helvetica, Arial, sans-serif; padding: 10px 18px; border-radius: 999px; border: 0; background: #101828; color: #fff; cursor: pointer; }
        .clinic { font-size: 15px; font-weight: 700; }
        .muted { color: #475467; }
        .rule { border-top: 2px solid #101828; margin: 10px 0; }
        .when { font-size: 19px; font-weight: 700; }
        .label { color: #475467; font-size: 10px; text-transform: uppercase; letter-spacing: 0.06em; margin-top: 10px; }
        @media print { body { background: #fff; } .slip { margin: 0 auto; border: 0; } .no-print { display: none; } }
    </style>
</head>
<body>
<div class="bar no-print"><button type="button" onclick="window.print()">Print slip</button></div>
<div class="slip">
    <div class="clinic">{{ $clinic->name }}</div>
    @if ($appointment->branch)
        <div class="muted">{{ $appointment->branch->name }}</div>
        @php $slipAddress = collect([$appointment->branch->address_line1, $appointment->branch->address_line2, $appointment->branch->city, $appointment->branch->pincode])->filter()->implode(', '); @endphp
        @if ($slipAddress)<div class="muted">{{ $slipAddress }}</div>@endif
        @if ($appointment->branch->phone ?: $clinic->contact_phone)<div class="muted">Phone: {{ $appointment->branch->phone ?: $clinic->contact_phone }}</div>@endif
    @endif
    <div class="rule"></div>
    <div class="label">Patient</div>
    <div><b>{{ $patient->full_name }}</b>@if ($patient->uhid) <span class="muted">· {{ $patient->uhid }}</span>@endif</div>
    <div class="label">Appointment</div>
    <div class="when">{{ $appointment->scheduled_at->format('D, d M Y') }}</div>
    <div class="when">{{ $appointment->scheduled_at->format('h:i A') }}</div>
    @if ($appointment->practitioner)
        <div class="label">With</div>
        <div>{{ $appointment->practitioner->name }}</div>
    @endif
    <div class="rule"></div>
    <div class="muted">Please come 10 minutes early. To change the time, call the clinic.</div>
    <div class="muted" style="font-size: 9.5px; margin-top: 8px;">Printed {{ $printedAt->format('d M Y, h:i A') }}</div>
</div>
</body>
</html>
