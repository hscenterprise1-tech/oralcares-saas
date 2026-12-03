{{--
    The page every company document sits on: the brand stripe, the masthead
    (OralCares in type, who is writing, and what this paper is), the document
    itself, and the footer. The browser view and the PDF are this one file.

    There is no logo; the wordmark is set in type, the way the product sets it.
    Nothing is invented: an address, a GSTIN or a phone number is printed only
    when the company profile has one.

    Expects: $docKind (a key of CompanyDocumentService::THEMES), $docType,
    $docNumber, $docDate ([label, date]), $pageTitle, $footerNote, $seller
    (?Organization). Optional: $forPdf, $pdfUrl (the browser view's download).
--}}
@use('App\Support\DocumentFormat', 'Fmt')
@php
    $forPdf = $forPdf ?? false;
    $theme = \App\Services\CompanyDocumentService::THEMES[$docKind];

    $legalName = $seller?->legal_name ?: ($seller?->name ?: 'OralCares Enterprise');
    $showLegalName = strcasecmp(trim($legalName), 'OralCares') !== 0;
    $place = collect([$seller?->address, $seller?->city, $seller?->state])->filter()->implode(', ');
    $taxLine = $seller?->gst ? 'GSTIN '.$seller->gst : '';
    $reach = collect([$seller?->email, $seller?->mobile, $seller?->website])->filter()->implode('  ·  ');
    $footerPlace = collect([$place, $reach])->filter()->implode("  ·  ");
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $pageTitle }} - OralCares</title>
    @include('crm.partials.document_styles', ['theme' => $theme, 'forPdf' => $forPdf])
</head>
<body>
    @if($forPdf)
        @include('crm.partials.document_chrome')
    @else
        <div class="toolbar">
            @isset($pdfUrl)
                <a class="btn ghost" href="{{ $pdfUrl }}">Download PDF</a>
            @endisset
            <button type="button" class="btn" onclick="window.print()">Print</button>
        </div>
    @endif

    <div class="sheet">
        <div class="page">
            <table class="mast">
                <tr>
                    <td style="width: 45%;">
                        <div class="wordmark">OralCares</div>
                        @if($showLegalName)
                            <div class="seller-name">{!! Fmt::text($legalName) !!}</div>
                        @endif
                    </td>
                    <td class="r" style="width: 55%;">
                        <div class="doctype">{{ $docType }}</div>
                        <div class="docno">{!! Fmt::text($docNumber) !!}</div>
                        <div class="docdate">{{ $docDate[0] }} {{ Fmt::date($docDate[1]) }}</div>
                    </td>
                </tr>
            </table>

            @yield('document')
        </div>

        @unless($forPdf)
            @include('crm.partials.document_chrome')
        @endunless
    </div>
</body>
</html>
