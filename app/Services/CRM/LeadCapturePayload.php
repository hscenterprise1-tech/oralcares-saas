<?php

namespace App\Services\CRM;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Turns what a lead marketplace, a lead ad or a forwarded email posts into the one
 * shape the capture address understands.
 *
 * Every provider names its fields its own way, and none of them can be asked to
 * rename them, so the translation lives here and the capture controller stays
 * ignorant of who is calling. Keys are compared without case or punctuation, and a
 * provider that wraps its payload in a `RESPONSE` object is unwrapped first.
 *
 * Anything missing simply comes back absent — whether a lead without a way to reach
 * the person is worth keeping is the controller's decision, not this class's.
 */
class LeadCapturePayload
{
    /** The channels a provider can post to, and the lead source each one files under. */
    public const CHANNELS = [
        'indiamart' => 'indiamart',
        'justdial' => 'justdial',
        'meta' => 'facebook',
        'email' => 'email',
    ];

    /**
     * @param  array<string, mixed>  $raw
     * @return array{name?: string, company?: string, phone?: string, email?: string, address?: string, city?: string, state?: string, postal_code?: string, message?: string, source: string, reference?: string}
     */
    public static function normalize(string $channel, array $raw): array
    {
        $raw = is_array($raw['RESPONSE'] ?? null) ? $raw['RESPONSE'] : $raw;

        $found = match ($channel) {
            'indiamart' => self::indiamart($raw),
            'justdial' => self::justdial($raw),
            'meta' => self::meta($raw),
            'email' => self::email($raw),
            default => [],
        };

        return array_filter($found, fn ($value) => filled($value)) + ['source' => self::CHANNELS[$channel] ?? 'website'];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, ?string>
     */
    protected static function indiamart(array $raw): array
    {
        $get = self::reader($raw);

        $product = $get('query_product_name');
        $message = trim(implode(' — ', array_filter([$product ? "Looking for: {$product}" : null, $get('query_message')])));

        return [
            'name' => $get('sender_name'),
            'company' => $get('sender_company'),
            'phone' => $get('sender_mobile') ?? $get('sender_mobile_alt'),
            'email' => $get('sender_email'),
            'address' => $get('sender_address'),
            'city' => $get('sender_city'),
            'state' => $get('sender_state'),
            'postal_code' => $get('sender_pincode'),
            'message' => $message,
            'reference' => $get('unique_query_id'),
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, ?string>
     */
    protected static function justdial(array $raw): array
    {
        $get = self::reader($raw);

        $wants = $get('category');
        $area = $get('area') ?? $get('brancharea');

        return [
            'name' => trim(($get('prefix') ?? '').' '.($get('name') ?? '')) ?: null,
            'company' => $get('company'),
            'phone' => $get('mobile') ?? $get('phone'),
            'email' => $get('email'),
            'address' => $area,
            'city' => $get('city'),
            'postal_code' => $get('pincode'),
            'message' => $wants ? "Searched on JustDial for: {$wants}" : null,
            'reference' => $get('leadid'),
        ];
    }

    /**
     * A lead ad arrives either flat (from Zapier or Make) or as Meta's own `field_data` list.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, ?string>
     */
    protected static function meta(array $raw): array
    {
        $fields = [];

        foreach ((array) ($raw['field_data'] ?? []) as $field) {
            $fields[self::key((string) ($field['name'] ?? ''))] = is_array($field['values'] ?? null) ? (string) ($field['values'][0] ?? '') : (string) ($field['values'] ?? '');
        }

        $get = self::reader($raw + $fields);

        return [
            'name' => $get('full_name') ?? $get('name') ?? trim(($get('first_name') ?? '').' '.($get('last_name') ?? '')) ?: null,
            'company' => $get('company_name') ?? $get('company'),
            'phone' => $get('phone_number') ?? $get('phone') ?? $get('mobile'),
            'email' => $get('email'),
            'city' => $get('city'),
            'state' => $get('state'),
            'postal_code' => $get('zip_code') ?? $get('post_code') ?? $get('postal_code'),
            'message' => $get('message'),
            'reference' => $get('leadgen_id') ?? $get('lead_id') ?? $get('id'),
        ];
    }

    /**
     * A forwarded enquiry email: the sender is the lead, and a phone number in the body is used if there is one.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, ?string>
     */
    protected static function email(array $raw): array
    {
        $get = self::reader($raw);

        $from = (string) ($get('from') ?? $get('sender') ?? '');
        $body = trim((string) ($get('text') ?? $get('body_plain') ?? $get('body') ?? strip_tags((string) $get('html'))));

        $address = preg_match('/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/', $from, $found) ? $found[0] : null;
        $name = trim(Str::before($from, '<'), " \t\"'") ?: null;
        $phone = preg_match('/(?:\+?91[\s-]?)?[6-9]\d{4}[\s-]?\d{5}/', $body, $number) ? $number[0] : null;

        return [
            'name' => $name && $name !== $address ? $name : null,
            'email' => $address,
            'phone' => $phone,
            'message' => trim(($get('subject') ? $get('subject').' — ' : '').Str::limit(preg_replace('/\s+/', ' ', $body) ?? '', 1500, '')),
            'reference' => $get('message_id'),
        ];
    }

    /**
     * A getter that ignores the case and punctuation of keys and treats blank as absent.
     *
     * @param  array<string, mixed>  $raw
     */
    protected static function reader(array $raw): \Closure
    {
        $flat = [];

        foreach ($raw as $name => $value) {
            if (is_scalar($value)) {
                $flat[self::key((string) $name)] = trim((string) $value);
            }
        }

        return fn (string $name): ?string => Arr::get($flat, self::key($name)) ?: null;
    }

    protected static function key(string $name): string
    {
        return Str::of($name)->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString();
    }
}
