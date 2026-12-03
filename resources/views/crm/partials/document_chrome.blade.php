{{--
    The parts of the page that belong to every page rather than to the
    document: the brand stripe along the top edge and the footer along the
    bottom. In the PDF they are fixed to the page and repeat on each one; in the
    browser they sit on the sheet.

    The PDF engine repeats a fixed element only when it is a direct child of
    <body>, so the layout includes this partial there, outside the sheet.

    Expects what the layout has: $seller, $footerNote, $legalName,
    $showLegalName.
--}}
@use('App\Support\DocumentFormat', 'Fmt')
<div class="stripe s1"></div>
<div class="stripe s2"></div>
<div class="stripe s3"></div>
<div class="foot">
    <div><b>OralCares</b>@if($showLegalName)  ·  {!! Fmt::text($legalName) !!}@endif @if($seller?->gst) · GSTIN {{ $seller->gst }}@endif</div>
    @if($footerPlace)<div>{!! Fmt::text($footerPlace) !!}</div>@endif
    <div>{!! Fmt::text($footerNote) !!}</div>
</div>
