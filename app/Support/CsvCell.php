<?php

namespace App\Support;

/** A value as a CSV cell; one that would start a spreadsheet formula is kept as text. */
class CsvCell
{
    public static function from(mixed $value): string
    {
        $text = is_bool($value) ? ($value ? 'Yes' : 'No') : (string) ($value ?? '');

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@'], true) && ! is_numeric($text) ? "'".$text : $text;
    }
}
