<?php

namespace App\Services\Marketing;

/**
 * Meta's rules for a message template, checked before anything is sent to Meta.
 *
 * Meta rejects a badly formed template after a review that can take a day, so
 * every rule it is known to enforce is checked here, where the answer is
 * immediate and says what to change.
 */
final class TemplateDefinition
{
    public const CATEGORIES = ['MARKETING', 'UTILITY'];

    public const MAX_BODY = 1024;

    public const MAX_BUTTONS = 3;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string> Field => message. Empty when the template is acceptable.
     */
    public static function errors(array $data): array
    {
        $errors = [];

        $name = (string) ($data['name'] ?? '');
        if (! preg_match('/^[a-z0-9_]{1,512}$/', $name)) {
            $errors['name'] = 'Use lowercase letters, numbers and underscores only, for example demo_reminder.';
        }

        if (! in_array($data['category'] ?? null, self::CATEGORIES, true)) {
            $errors['category'] = 'Choose Marketing or Utility.';
        }

        if (! preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', (string) ($data['language'] ?? ''))) {
            $errors['language'] = 'Use a language code such as en or en_US.';
        }

        $body = trim((string) ($data['body'] ?? ''));
        if ($body === '') {
            $errors['body'] = 'The message cannot be empty.';
        } elseif (mb_strlen($body) > self::MAX_BODY) {
            $errors['body'] = 'The message can be at most '.self::MAX_BODY.' characters.';
        } else {
            $count = self::variableCount($body);

            if ($count === null) {
                $errors['body'] = 'Number the blanks in order without gaps: {{1}}, {{2}}, {{3}}.';
            } elseif ($count > 0 && (preg_match('/^\s*\{\{\d+\}\}/', $body) || preg_match('/\{\{\d+\}\}\s*$/', $body))) {
                $errors['body'] = 'A message cannot start or end with a blank. Put some words before the first and after the last.';
            } else {
                $examples = array_values(array_filter(array_map('trim', (array) ($data['examples'] ?? [])), fn ($value) => $value !== ''));

                if (count($examples) !== $count) {
                    $errors['examples'] = $count === 0
                        ? 'This message has no blanks, so it needs no sample values.'
                        : "Give a sample value for each of the {$count} blank(s). Meta uses them to review the message.";
                }
            }
        }

        $header = trim((string) ($data['header'] ?? ''));
        if ($header !== '' && (mb_strlen($header) > 60 || str_contains($header, '{{'))) {
            $errors['header'] = 'The heading can be at most 60 characters and cannot contain blanks.';
        }

        $footer = trim((string) ($data['footer'] ?? ''));
        if ($footer !== '' && (mb_strlen($footer) > 60 || str_contains($footer, '{{'))) {
            $errors['footer'] = 'The footer can be at most 60 characters and cannot contain blanks.';
        }

        $buttons = array_values(array_filter(array_map('trim', (array) ($data['buttons'] ?? [])), fn ($value) => $value !== ''));
        if (count($buttons) > self::MAX_BUTTONS) {
            $errors['buttons'] = 'WhatsApp allows at most '.self::MAX_BUTTONS.' reply buttons.';
        } elseif (count($buttons) !== count(array_unique(array_map('mb_strtolower', $buttons)))) {
            $errors['buttons'] = 'Each button needs its own label.';
        } elseif (collect($buttons)->contains(fn (string $label) => mb_strlen($label) > 25)) {
            $errors['buttons'] = 'A button label can be at most 25 characters.';
        }

        return $errors;
    }

    /**
     * How many blanks the text has, or null if they are not numbered 1..n in order.
     */
    public static function variableCount(string $text): ?int
    {
        preg_match_all('/\{\{(\d+)\}\}/', $text, $matches);

        $numbers = array_values(array_unique(array_map('intval', $matches[1])));
        sort($numbers);

        if ($numbers === []) {
            return str_contains($text, '{{') ? null : 0;
        }

        return $numbers === range(1, count($numbers)) ? count($numbers) : null;
    }
}
