<?php

namespace App\Support;

use App\Models\Clinic;

/**
 * The colour a clinic prints its bills and prescriptions in. Kept in
 * `clinics.billing_config`; teal until the clinic picks another.
 */
final class PrintDesign
{
    /** @var array<string, array{0: string, 1: string}> name => [ink, light tint] */
    public const COLOURS = [
        'teal' => ['#0f766e', '#e6f6f5'],
        'blue' => ['#1d4ed8', '#e8effd'],
        'violet' => ['#6d28d9', '#f1ebfc'],
        'maroon' => ['#9f1239', '#fbe9ee'],
        'black' => ['#101828', '#f2f4f7'],
    ];

    public static function name(Clinic $clinic): string
    {
        $chosen = $clinic->billing_config['print_colour'] ?? null;

        return array_key_exists((string) $chosen, self::COLOURS) ? $chosen : 'teal';
    }

    /** @return array{0: string, 1: string} */
    public static function colours(Clinic $clinic): array
    {
        return self::COLOURS[self::name($clinic)];
    }
}
