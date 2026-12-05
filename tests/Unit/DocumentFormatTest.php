<?php

use App\Support\DocumentFormat;

/*
 * How a figure or a line of free text is written on a company document.
 * Pure formatting, so it needs no application.
 */

it('groups rupees the Indian way, always to two decimals', function (float|int|string|null $amount, string $written) {
    expect(DocumentFormat::money($amount))->toBe($written);
})->with([
    'nothing' => [0, '0.00'],
    'null' => [null, '0.00'],
    'hundreds' => [999.5, '999.50'],
    'thousands' => [17100, '17,100.00'],
    'lakh' => [118000, '1,18,000.00'],
    'ten lakh' => ['1234567.891', '12,34,567.89'],
    'crore' => [123456789, '12,34,56,789.00'],
    'a refund' => [-4999, '-4,999.00'],
]);

it('puts the rupee sign in front of an amount, in the font that has it', function () {
    expect(DocumentFormat::inr(118000))->toBe('<span class="rs">₹</span>&nbsp;1,18,000.00');
});

it('writes a quantity or a rate without trailing zeros', function (float|int|string $number, string $written) {
    expect(DocumentFormat::plain($number))->toBe($written);
})->with([
    ['2.00', '2'],
    [4.5, '4.5'],
    [9, '9'],
    ['18.00', '18'],
    ['2.75', '2.75'],
]);

it('writes a date the way the documents do, or a fallback when there is none', function () {
    expect(DocumentFormat::date('2026-09-17'))->toBe('17 Sep 2026')
        ->and(DocumentFormat::date(null))->toBe('-')
        ->and(DocumentFormat::date('', 'n/a'))->toBe('n/a');
});

it('escapes free text so it cannot add markup to a document', function () {
    expect(DocumentFormat::text('<b>Dr. Rao & Sons</b>'))->toBe('&lt;b&gt;Dr. Rao &amp; Sons&lt;/b&gt;');
});

it('sets a character the built-in font cannot draw in a font that can', function () {
    expect(DocumentFormat::text('Fee ₹500 – paid'))->toBe('Fee <span class="uni">₹</span>500 – paid')
        ->and(DocumentFormat::text('Zoë Müller'))->toBe('Zoë Müller')
        ->and(DocumentFormat::text('दंत clinic'))->toBe('<span class="uni">दंत</span> clinic');
});

it('keeps the line breaks of free text', function () {
    expect(DocumentFormat::lines("One\nTwo & three"))->toBe("One<br />\nTwo &amp; three");
});

it('starts each numbered point on its own line, and leaves other numbers where they are', function (string $text, string $written) {
    expect(DocumentFormat::points($text))->toBe($written);
})->with([
    'typed as one paragraph' => ['1. Valid for 30 days. 2. Pay in advance; 3. No refunds.', "1. Valid for 30 days.<br />\n2. Pay in advance;<br />\n3. No refunds."],
    'already on separate lines' => ["1. One.\n2. Two.", "1. One.<br />\n2. Two."],
    'a number out of turn' => ['1. Covers release 5. 7. Not a point.', '1. Covers release 5. 7. Not a point.'],
    'text that is not a numbered list' => ['Covers version 1. 2. Support is separate.', 'Covers version 1. 2. Support is separate.'],
]);
