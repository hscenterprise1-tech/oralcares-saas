<?php

namespace App\Services\Marketing;

use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppTemplate;

/**
 * Which of the templates the CRM sends by name an account actually has.
 *
 * The CRM looks its templates up by exact name, and a missing one fails
 * quietly: the message is logged, never sent, and nobody is told. This is what
 * turns that into something visible on the Templates page.
 */
class CrmTemplateRequirements
{
    /**
     * @return list<array<string, mixed>>
     */
    public function forAccount(MarketingWhatsAppAccount $account): array
    {
        $have = MarketingWhatsAppTemplate::query()
            ->where('whatsapp_account_id', $account->id)
            ->whereIn('name', array_keys($this->all()))
            ->get()
            ->keyBy('name');

        return collect($this->all())
            ->map(fn (array $definition, string $key) => [
                'key' => $key,
                'label' => $definition['label'],
                'purpose' => $definition['purpose'],
                'category' => $definition['category'],
                'body' => $definition['body'],
                'variables' => $definition['variables'],
                'buttons' => $definition['buttons'],
                /* `missing` is ours; every other status is Meta's. */
                'status' => $have->get($key)?->status ?? 'missing',
            ])
            ->values()
            ->all();
    }

    /**
     * The form fields for one required template, ready to submit.
     *
     * @return array<string, mixed>|null
     */
    public function definition(string $key): ?array
    {
        $definition = $this->all()[$key] ?? null;

        if (! $definition) {
            return null;
        }

        return [
            'name' => $key,
            'language' => 'en',
            'category' => $definition['category'],
            'header' => null,
            'body' => $definition['body'],
            'footer' => null,
            'buttons' => $definition['buttons'],
            'examples' => $definition['examples'],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function all(): array
    {
        return config('crm_whatsapp_templates', []);
    }
}
