{{--
    The one stylesheet behind every company document: quotation, proforma
    invoice, tax invoice, payment receipt, credit note. They differ in one
    colour (the theme) and in what they say, never in how they are built.

    Written for the PDF engine first, because it is the stricter reader: tables
    and floats instead of flexbox or grid, plain hex colours instead of custom
    properties, and only the two font weights the built-in Helvetica has. The
    browser view uses the same rules, plus a sheet, a toolbar and a print mode.

    The built-in Helvetica has no rupee sign, so the sign (and any other
    character it cannot draw) is set in DejaVu Sans through `.rs` and `.uni`.

    Expects: $theme (accent, tint, line), $forPdf (bool).
--}}
@php
    $accent = $theme['accent'];
    $tint = $theme['tint'];
    $line = $theme['line'];
@endphp
<style>
    @if($forPdf)
        @page { margin: 30pt 0 58pt 0; }
    @else
        @page { size: A4; margin: 0; }
    @endif

    {{-- Not `html, body`: the PDF engine takes the page margin from the root element, so a reset on `html` would throw it away. --}}
    body { margin: 0; padding: 0; }
    body {
        font-family: Helvetica, Arial, sans-serif;
        font-size: 9pt;
        line-height: 1.4;
        color: #333A47;
        background: #FFFFFF;
    }
    table { width: 100%; border-collapse: collapse; }
    td, th { padding: 0; vertical-align: top; text-align: left; }
    .r { text-align: right; }
    .rs, .uni { font-family: 'DejaVu Sans', Helvetica, sans-serif; }
    .page { padding: 0 38pt; }

    /* The brand stripe, on every page */
    .stripe { height: 5pt; }
    @if($forPdf)
        .stripe { position: fixed; top: -30pt; }
        .s1 { left: 0; width: 298pt; background: #12A0B5; }
        .s2 { left: 298pt; width: 178pt; background: #3B6FE0; }
        .s3 { left: 476pt; width: 120pt; background: #7C5CD6; }
    @else
        .stripe { position: absolute; top: 0; }
        .s1 { left: 0; width: 50%; background: #12A0B5; }
        .s2 { left: 50%; width: 30%; background: #3B6FE0; }
        .s3 { left: 80%; width: 20%; background: #7C5CD6; }
    @endif

    /* Masthead: who is writing, and what this paper is */
    .mast { margin: 0 0 12pt; }
    .wordmark { font-size: 23pt; font-weight: bold; color: #0A2540; letter-spacing: -0.7pt; line-height: 1.1; }
    .seller-name { margin-top: 5pt; font-size: 8.6pt; font-weight: bold; color: #0A2540; }
    .seller-line { font-size: 7.6pt; color: #6B7385; line-height: 1.55; }
    .doctype { font-size: 19pt; font-weight: bold; color: {{ $accent }}; line-height: 1.1; }
    .docno { margin-top: 5pt; font-size: 11.5pt; font-weight: bold; color: #0A2540; }
    .docdate { margin-top: 1pt; font-size: 8.2pt; color: #6B7385; }

    /* The summary: who it is for, how much, and where it stands */
    .hero { background: {{ $tint }}; border: 0.75pt solid {{ $line }}; border-radius: 12pt; padding: 12pt 18pt 11pt; margin: 0 0 8pt; }
    .eyebrow { font-size: 6.8pt; font-weight: bold; letter-spacing: 1pt; text-transform: uppercase; color: {{ $accent }}; }
    .party { margin-top: 4pt; font-size: 13.5pt; font-weight: bold; color: #0A2540; line-height: 1.2; }
    .party-line { margin-top: 1.5pt; font-size: 8pt; color: #4B5568; line-height: 1.45; }
    .amount { margin-top: 3pt; font-size: 23pt; font-weight: bold; color: {{ $accent }}; line-height: 1.15; }
    .chip {
        display: inline-block; margin-top: 7pt; padding: 3.5pt 10pt;
        background: #FFFFFF; border: 0.75pt solid {{ $line }}; border-radius: 12pt;
        font-size: 7.4pt; font-weight: bold; letter-spacing: 0.7pt; text-transform: uppercase; color: {{ $accent }};
    }

    /* A strip of small facts */
    .facts { margin: 0 0 4pt; table-layout: fixed; }
    .facts td { padding: 6pt 12pt 6pt 0; border-bottom: 0.75pt solid #E6E9F0; }
    .k { font-size: 6.6pt; font-weight: bold; letter-spacing: 0.8pt; text-transform: uppercase; color: #8A93A6; }
    .v { margin-top: 2pt; font-size: 8.8pt; font-weight: bold; color: #0A2540; line-height: 1.3; }

    .note { margin: 10pt 0 0; padding: 8pt 12pt; background: #F6F8FB; border-left: 3pt solid {{ $accent }}; font-size: 8pt; color: #4B5568; line-height: 1.5; }

    .sec { margin: 12pt 0 4pt; font-size: 6.8pt; font-weight: bold; letter-spacing: 1pt; text-transform: uppercase; color: {{ $accent }}; }

    /* Line items */
    .items { margin: 12pt 0 0; border-top: 1.5pt solid {{ $accent }}; }
    .items th {
        padding: 7pt 8pt; background: #F4F6FA;
        font-size: 6.8pt; font-weight: bold; letter-spacing: 0.7pt; text-transform: uppercase; color: #5B6475;
    }
    .items td { padding: 6.5pt 8pt; border-bottom: 0.75pt solid #E6E9F0; font-size: 9pt; color: #333A47; }
    .items .n { width: 24pt; color: #8A93A6; }
    .items .num { text-align: right; white-space: nowrap; }
    .items td.num { font-weight: bold; color: #0A2540; }
    .item-title { font-weight: bold; color: #0A2540; }
    .item-kind { margin-top: 1.5pt; font-size: 6.6pt; font-weight: bold; letter-spacing: 0.8pt; text-transform: uppercase; color: {{ $accent }}; }
    .item-desc { margin-top: 1.5pt; font-size: 7.8pt; color: #6B7385; line-height: 1.45; }
    .items tr { page-break-inside: avoid; }

    /* Words and payment details on the left, the sums on the right */
    .split { margin: 12pt 0 0; }
    .split .left { width: 54%; padding-right: 20pt; }
    .split .right { width: 46%; }
    .words .t { margin-top: 3pt; font-size: 8.6pt; font-weight: bold; color: #0A2540; line-height: 1.45; }

    .totals td { padding: 3.2pt 0; font-size: 8.8pt; color: #4B5568; }
    .totals td.v { text-align: right; font-weight: bold; color: #0A2540; }
    .totals tr.tax td { color: {{ $accent }}; }
    .totals tr.tax td.v { color: {{ $accent }}; }
    .totals tr.minus td.v { color: #B23A1E; }
    .grand { margin-top: 7pt; padding: 10pt 14pt; background: {{ $accent }}; border-radius: 9pt; }
    .grand td { color: #FFFFFF; vertical-align: middle; }
    .grand .gl { font-size: 7.6pt; font-weight: bold; letter-spacing: 0.9pt; text-transform: uppercase; }
    .grand .gv { font-size: 13.5pt; font-weight: bold; text-align: right; }
    .after td { padding: 4pt 0; font-size: 8.6pt; color: #4B5568; }
    .after td.v { text-align: right; font-weight: bold; color: #0A2540; }
    .after tr.due td, .after tr.due td.v { color: {{ $accent }}; }

    /* Payment details the customer pays into */
    .pay { margin-top: 12pt; padding: 8pt 13pt; background: #F7F9FC; border: 0.75pt solid #E6E9F0; border-radius: 9pt; }
    .pay td { padding: 1.6pt 0; font-size: 7.8pt; color: #6B7385; }
    .pay td.pv { font-weight: bold; color: #0A2540; font-size: 8.4pt; }
    .pay td.pl { width: 72pt; }

    /* Money received, refunded, credited */
    .ledger { margin: 0; }
    .ledger th { padding: 6pt 8pt; background: #F4F6FA; font-size: 6.6pt; font-weight: bold; letter-spacing: 0.7pt; text-transform: uppercase; color: #5B6475; }
    .ledger td { padding: 6.5pt 8pt; border-bottom: 0.75pt solid #E6E9F0; font-size: 8.4pt; color: #333A47; }
    .ledger .num { text-align: right; white-space: nowrap; font-weight: bold; color: #0A2540; }
    .ledger tr { page-break-inside: avoid; }

    /* Where the account stood: three figures side by side */
    .position { margin: 14pt 0 0; table-layout: fixed; }
    .position td { padding: 10pt 14pt; background: #F7F9FC; border: 0.75pt solid #E6E9F0; }
    .position .pv { margin-top: 3pt; font-size: 12pt; font-weight: bold; color: #0A2540; }
    .position td.hi { background: {{ $tint }}; border-color: {{ $line }}; }
    .position td.hi .pv { color: {{ $accent }}; }

    /* Terms */
    .terms { table-layout: fixed; }
    .terms td { padding: 3pt 0; font-size: 8pt; color: #5B6475; line-height: 1.5; border-bottom: 0.75pt solid #EEF0F5; }
    .terms td.tl { width: 112pt; padding-right: 12pt; font-weight: bold; color: #0A2540; }
    .terms tr { page-break-inside: avoid; }

    .sign { margin-top: 30pt; width: 190pt; float: right; page-break-inside: avoid; }
    .sign .for { font-size: 8pt; color: #6B7385; }
    .sign .rule { height: 30pt; border-bottom: 0.75pt solid #A9B1C0; }
    .sign .cap { margin-top: 3pt; font-size: 7.4pt; font-weight: bold; color: #0A2540; }
    .clear { clear: both; height: 1pt; font-size: 1pt; }

    /* The footer, on every page */
    .foot { border-top: 0.75pt solid #E3E7EE; padding-top: 6pt; font-size: 7.2pt; color: #8A93A6; line-height: 1.5; }
    .foot b { color: #4B5568; }
    @if($forPdf)
        .foot { position: fixed; bottom: -48pt; left: 38pt; width: 519pt; height: 32pt; }
    @else
        .foot { margin: 26pt 38pt 0; padding-bottom: 20pt; }
    @endif

    {{-- The modern, quiet look: no boxes or fills, one hairline rule, big plain type, the document's colour only on its status. --}}
    .page { padding: 0 44pt; }
    .mast { margin-bottom: 16pt; }
    .wordmark { font-size: 17pt; letter-spacing: -0.4pt; }
    .doctype { font-size: 21pt; font-weight: normal; letter-spacing: -0.6pt; }
    .docno { font-size: 10pt; color: #0A2540; }
    .hero { border: 0; border-radius: 16pt; padding: 12pt 20pt 10pt; margin: 0 0 8pt; }
    .party { font-size: 14pt; }
    .amount { font-size: 28pt; font-weight: normal; letter-spacing: -0.6pt; }
    .chip { background: {{ $accent }}; border: 0; color: #FFFFFF; padding: 4pt 11pt; border-radius: 12pt; }
    .facts td { border-bottom: 0; }
    .note { border-left: 0; border-radius: 8pt; background: {{ $tint }}; color: #4B5568; }
    .items { border-top: 0; }
    .items th { background: {{ $tint }}; color: {{ $accent }}; }
    .items th:first-child { border-radius: 0; }
    .grand { border-radius: 14pt; padding: 9pt 18pt; }
    .grand .gv { font-size: 17pt; font-weight: normal; letter-spacing: -0.4pt; }
    .pay { border-radius: 12pt; background: {{ $tint }}; border: 0; }
    .ledger th { background: {{ $tint }}; color: {{ $accent }}; }
    .position td { border: 0; border-radius: 0; background: {{ $tint }}; }
    .position td.hi { background: {{ $accent }}; }
    .position td.hi .k, .position td.hi .pv { color: #FFFFFF; }
    .position .pv { font-weight: normal; font-size: 13pt; }
    {{-- One page, true edges: the coloured bands reach 12pt past the text so every text edge lines up, and weight is kept for titles only. --}}
    body { font-size: 8.4pt; line-height: 1.35; }
    .mast { margin-bottom: 10pt; }
    .wordmark { font-size: 16pt; }
    .seller-name { margin-top: 3pt; font-size: 8pt; }
    .seller-line { font-size: 7.2pt; line-height: 1.4; }
    .docno { margin-top: 3pt; }
    .hero { margin: 0 -12pt 6pt; padding: 10pt 12pt 8pt; }
    .amount { font-size: 24pt; margin-top: 1pt; }
    .party { font-size: 13pt; margin-top: 2pt; }
    .chip { margin-top: 3pt; padding: 3pt 10pt; }
    .facts { margin: 0 0 2pt; }
    .facts td { padding: 5pt 10pt 5pt 0; }
    .v { font-weight: normal; font-size: 8.6pt; }
    .note { margin: 6pt -12pt 0; padding: 6pt 12pt; font-size: 7.4pt; line-height: 1.4; }
    .items { margin-top: 8pt; }
    .items th { padding: 5pt 8pt; }
    .items th:first-child, .items td:first-child { padding-left: 0; }
    .items th:last-child, .items td:last-child { padding-right: 0; }
    .items td { padding-top: 5pt; padding-bottom: 5pt; font-size: 8.6pt; }
    .items td.num { font-weight: normal; }
    .items th, .ledger th { text-align: left; }
    .items th.num, .ledger th.num { text-align: right; }
    .item-desc { font-size: 7.2pt; margin-top: 1pt; }
    .split { margin-top: 8pt; }
    .totals td { padding: 2.2pt 0; font-size: 8.4pt; }
    .totals td.v, .after td.v { font-weight: normal; }
    .grand { margin: 5pt -12pt 0 0; padding: 8pt 14pt; }
    .grand .gv { font-size: 15pt; }
    .words .t { font-size: 8.2pt; font-weight: normal; }
    .pay { margin: 8pt 0 0 -12pt; padding: 7pt 12pt; }
    .pay td { padding: 1pt 0; font-size: 7.4pt; }
    .pay td.pv { font-weight: normal; font-size: 7.8pt; }
    .sec { margin: 8pt 0 3pt; }
    .ledger td { padding: 4.5pt 8pt; font-size: 8pt; }
    .ledger th:first-child, .ledger td:first-child { padding-left: 0; }
    .ledger th:last-child, .ledger td:last-child { padding-right: 0; }
    .ledger .num { font-weight: normal; }
    .terms td { padding: 2pt 0; font-size: 7.3pt; line-height: 1.4; }
    .terms td.tl { width: 100pt; font-weight: normal; color: #0A2540; }
    .position { margin-top: 8pt; }
    .position td { padding: 8pt 12pt; }
    .sign { margin-top: 14pt; }
    .sign .rule { height: 22pt; }
    @if($forPdf)
        @page { margin: 24pt 0 52pt 0; }
        .stripe { top: -24pt; }
        .foot { left: 44pt; width: 507pt; bottom: -42pt; }
    @endif

    {{-- Bigger, bolder to read: a solid colour hero, large figures, and only the few facts that matter. --}}
    body { font-size: 10pt; line-height: 1.4; }
    .wordmark { font-size: 21pt; }
    .seller-name { font-size: 9pt; }
    .doctype { font-size: 20pt; color: {{ $accent }}; white-space: nowrap; }
    .docno { font-size: 12pt; font-weight: bold; }
    .docdate { font-size: 9.5pt; }
    .mast { margin-bottom: 14pt; }
    .hero { background: {{ $accent }}; margin: 0 -12pt 10pt; padding: 16pt 20pt 14pt; border-radius: 18pt; }
    .hero .eyebrow { color: {{ $line }}; font-size: 7.6pt; }
    .party { color: #FFFFFF; font-size: 18pt; margin-top: 4pt; }
    .party-line { color: {{ $line }}; font-size: 9.5pt; }
    .amount { color: #FFFFFF; font-size: 34pt; margin-top: 3pt; }
    .chip { background: #FFFFFF; color: {{ $accent }}; font-size: 8.4pt; padding: 4pt 12pt; margin-top: 6pt; }
    .k { font-size: 7.4pt; }
    .v { font-size: 11pt; margin-top: 3pt; color: #0A2540; }
    .facts td { padding: 8pt 10pt 8pt 0; }
    .note { font-size: 8.4pt; }
    .items th { font-size: 7.8pt; padding: 7pt 8pt; }
    .items td { font-size: 10.5pt; padding-top: 8pt; padding-bottom: 8pt; }
    .item-title { font-size: 10.5pt; }
    .item-desc { font-size: 8.4pt; }
    .totals td { font-size: 10pt; padding: 3.5pt 0; }
    .grand { padding: 12pt 18pt; }
    .grand .gl { font-size: 7.4pt; }
    .grand .gv { font-size: 16pt; white-space: nowrap; }
    .words .t { font-size: 9.6pt; }
    .pay td { font-size: 8.6pt; }
    .pay td.pv { font-size: 9pt; }
    .terms td { font-size: 8pt; }
    .position .pv { font-size: 15pt; }
    .ledger td { font-size: 9pt; }
    .foot { height: 42pt; font-size: 7.4pt; }
    .foot div { width: 390pt; }
    @if($forPdf)
        .foot { bottom: -38pt; }
    @endif

    .receipt-top { text-align: center; padding: 14pt 0 10pt; }
    .tick { width: 56pt; height: 56pt; margin: 0 auto 10pt; border-radius: 28pt; background: {{ $accent }}; color: #FFFFFF; font-size: 28pt; line-height: 56pt; text-align: center; }
    .receipt-title { font-size: 13pt; color: #4B5568; }
    .receipt-amount { margin-top: 4pt; font-size: 42pt; letter-spacing: -1pt; color: {{ $accent }}; line-height: 1.15; }
    .receipt-from { margin-top: 4pt; font-size: 11pt; color: #4B5568; }
    .receipt-top .chip { margin-top: 8pt; }
    .ticket { margin: 10pt 0 0; padding: 8pt 20pt; background: {{ $tint }}; border-radius: 16pt; }
    .ticket td { padding: 7pt 0; border-bottom: 0.75pt solid {{ $line }}; font-size: 10pt; }
    .ticket tr:last-child td { border-bottom: 0; }
    .ticket .tk { width: 40%; color: #6B7385; }
    .ticket .tv { text-align: right; color: #0A2540; font-weight: bold; }
    .offer { margin: 0 0 6pt; padding: 11pt 16pt; background: {{ $tint }}; border-radius: 14pt; }
    .offer-title { font-size: 12pt; font-weight: bold; color: #0A2540; }
    .offer-amount { width: 120pt; font-size: 14pt; color: {{ $accent }}; vertical-align: middle; white-space: nowrap; }
    .offer .item-desc { color: #5B6475; }

    {{-- Alignment: every coloured block spans exactly the text column, nothing sticks out, and the gaps between blocks are one size. --}}
    .hero { margin: 0 0 10pt; padding: 16pt 20pt 14pt; }
    .note { margin: 10pt 0 0; padding: 8pt 14pt; }
    .facts { margin: 0 0 6pt; }
    .facts td { padding: 8pt 10pt 8pt 0; }
    .items { margin: 10pt 0 0; }
    .split { margin: 12pt 0 0; }
    .split .left { width: 50%; padding-right: 24pt; }
    .split .right { width: 50%; }
    .grand { margin: 8pt 0 0; padding: 11pt 16pt; }
    .pay { margin: 12pt 0 0; padding: 10pt 14pt; }
    .words { margin: 0; }
    .sec { margin: 14pt 0 6pt; }
    .offer { margin: 0 0 6pt; padding: 11pt 16pt; }
    .position { margin: 10pt 0 0; }
    .position td { padding: 10pt 16pt; }
    .ticket { margin: 10pt 0 0; }
    .terms td.tl { width: 130pt; }
    .totals td { padding: 3pt 0; }

    .hero { padding: 12pt 20pt 10pt; margin-bottom: 8pt; }
    .amount { font-size: 30pt; }
    .facts td { padding: 6pt 10pt 6pt 0; }
    .offer { padding: 8pt 16pt; margin-bottom: 5pt; }
    .sec { margin: 10pt 0 5pt; }
    .split { margin-top: 8pt; }
    .pay { margin-top: 8pt; padding: 8pt 14pt; }
    .terms td { padding: 1.6pt 0; font-size: 7.6pt; }
    .grand { padding: 9pt 16pt; }

    @unless($forPdf)
        body { background: #EEF1F6; }
        .toolbar { width: 595pt; max-width: calc(100% - 24px); margin: 18px auto 12px; text-align: right; }
        .btn {
            display: inline-block; margin-left: 6px; padding: 9px 18px; border: 1px solid {{ $accent }}; border-radius: 999px;
            background: {{ $accent }}; color: #FFFFFF; font: bold 12px/1 Helvetica, Arial, sans-serif; text-decoration: none; cursor: pointer;
        }
        .btn.ghost { background: #FFFFFF; color: #0A2540; border-color: #D5DAE3; }
        .sheet { position: relative; width: 595pt; max-width: 100%; margin: 0 auto 36px; padding: 30pt 0 6pt; background: #FFFFFF; border-radius: 10px; overflow: hidden; box-shadow: 0 1px 2px rgba(10, 37, 64, 0.06), 0 14px 34px rgba(10, 37, 64, 0.08); }
        @media print {
            body { background: #FFFFFF; }
            .toolbar { display: none; }
            .sheet { width: auto; margin: 0; border-radius: 0; box-shadow: none; }
        }
        {{-- A phone reading the page, never the printer: A4 keeps the paper layout. --}}
        @media screen and (max-width: 640px) {
            .page { padding: 0 16px; }
            .foot { margin: 20px 16px 0; height: auto; }
            .foot div { width: auto; }

            /* Only the layout tables stack. Direct children, so the sums inside the right-hand cell keep label and figure on one line. `!important` beats the inline widths. */
            .mast > tbody > tr > td, .hero > table > tbody > tr > td, .split > tbody > tr > td { display: block; width: 100% !important; text-align: left; }
            .mast > tbody > tr > td + td, .hero > table > tbody > tr > td + td, .split > tbody > tr > td + td { padding-top: 14px; }
            .hero .r, .mast .r { text-align: left; }
            .split .left { padding: 0; }
            .facts, .facts tbody, .facts tr { display: block; }
            .facts td { display: inline-block; width: 48%; box-sizing: border-box; border: 0; }
            .position, .position tbody, .position tr { display: block; }
            .position { margin-bottom: 12px; }
            .offer-amount { width: auto; padding-left: 12px; }
            .position td { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 9px 14px; }
            .position .pv { margin-top: 0; text-align: right; }
            /* Steps are sentences, not a label and a figure: they read left to right at text size. */
            .position.steps td { justify-content: flex-start; }
            .position.steps .k { flex: none; white-space: nowrap; }
            .position.steps .pv { font-size: 10pt; text-align: left; }

            /* A six-column table cannot fit a phone, so each line reads as a small block of label and figure. */
            .stack, .stack tbody, .stack tr, .stack td { display: block; }
            .stack thead, .stack td.n { display: none; }
            .stack tr { padding: 8px 0; border-bottom: 1px solid #E6E9F0; }
            .stack td { padding: 1px 0; border: 0; overflow-wrap: anywhere; }
            .stack td[data-label] { display: flex; justify-content: space-between; gap: 12px; text-align: right; }
            .stack td[data-label]::before { content: attr(data-label); font-weight: normal; color: #6B7385; text-align: left; white-space: nowrap; }

            .terms, .terms tbody, .terms tr, .terms td { display: block; }
            .terms td.tl { width: auto; padding-bottom: 0; border-bottom: 0; font-weight: bold; }
            .receipt-amount { font-size: 30pt; }
            .sign { float: none; }
        }
    @endunless
</style>
