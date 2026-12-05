<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * How a figure, a date or a line of free text is written on a company
 * document, so a quotation, an invoice and a receipt never format the same
 * thing three ways.
 */
class DocumentFormat
{
    /**
     * What the page's own font can draw: Windows-1252, the character set of the
     * PDF's built-in Helvetica. Anything outside it (the rupee sign, a
     * typographic minus, an accented letter from another script) needs a font
     * that has the glyph, or it prints as a question mark.
     */
    private const DRAWABLE = '\x{20}-\x{7E}\x{A0}-\x{FF}\x{20AC}\x{201A}\x{0192}\x{201E}\x{2026}\x{2020}\x{2021}\x{02C6}\x{2030}\x{0160}\x{2039}\x{0152}\x{017D}\x{2018}\x{2019}\x{201C}\x{201D}\x{2022}\x{2013}\x{2014}\x{02DC}\x{2122}\x{0161}\x{203A}\x{0153}\x{017E}\x{0178}';

    /**
     * An amount grouped the Indian way, with two decimals: 118000 reads
     * 1,18,000.00. The same grouping the screens use, so a figure looks the
     * same on the page and on the paper.
     */
    public static function money(float|int|string|null $amount): string
    {
        $value = round((float) $amount, 2);
        [$whole, $paise] = explode('.', number_format(abs($value), 2, '.', ''));

        if (strlen($whole) > 3) {
            $thousands = substr($whole, -3);
            $rest = substr($whole, 0, -3);
            $whole = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$thousands;
        }

        return ($value < 0 ? '-' : '').$whole.'.'.$paise;
    }

    /**
     * An amount with the rupee sign in front, as markup: the sign is set in a
     * font that has it.
     */
    public static function inr(float|int|string|null $amount): string
    {
        return '<span class="rs">₹</span>&nbsp;'.e(self::money($amount));
    }

    /** A quantity or a rate without its trailing zeros: 2.00 reads 2, 4.50 reads 4.5. */
    public static function plain(float|int|string|null $number): string
    {
        return rtrim(rtrim(number_format((float) $number, 2, '.', ''), '0'), '.');
    }

    public static function date(mixed $date, string $fallback = '-'): string
    {
        if ($date === null || $date === '') {
            return $fallback;
        }

        return Carbon::parse($date)->format('d M Y');
    }

    /**
     * Free text made safe for the page: escaped, with any character the page's
     * own font cannot draw set in a font that can.
     */
    public static function text(?string $value): string
    {
        $escaped = e((string) $value);

        return preg_replace_callback(
            '/[^'.self::DRAWABLE.'\s]+/u',
            fn (array $run) => '<span class="uni">'.$run[0].'</span>',
            $escaped,
        ) ?? $escaped;
    }

    /** Free text that keeps its line breaks. */
    public static function lines(?string $value): string
    {
        return nl2br(self::text($value));
    }

    /**
     * Free text whose own numbering ("1. … 2. …") starts each point on its own
     * line, even when it was typed as one paragraph. Only text that opens with
     * "1." is touched, and only at the next number in turn after a full stop.
     */
    public static function points(?string $value): string
    {
        $value = (string) $value;

        if (preg_match('/^\s*1\.\s/', $value) === 1) {
            $number = 2;

            do {
                $value = preg_replace('/(?<=[.;])\s+(?='.$number.'\.\s)/', "\n", $value, 1, $found) ?? $value;
                $number++;
            } while ($found === 1);
        }

        return self::lines($value);
    }
}
