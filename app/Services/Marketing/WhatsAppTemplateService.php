<?php

namespace App\Services\Marketing;

use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppTemplate;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class WhatsAppTemplateService
{
    public function __construct(
        protected WhatsAppManager $whatsappManager
    ) {}

    /**
     * Fetch templates from provider and synchronize locally for the given WhatsApp account.
     */
    public function syncTemplates(MarketingWhatsAppAccount $account): array
    {
        $driver = $this->whatsappManager->driver($account->provider);

        // Fetch templates via provider API
        $remoteTemplates = $driver->getTemplates($account);

        $created = 0;
        $updated = 0;

        foreach ($remoteTemplates as $tmplData) {
            $template = MarketingWhatsAppTemplate::updateOrCreate(
                [
                    'whatsapp_account_id' => $account->id,
                    'name' => $tmplData['name'],
                    'language' => $tmplData['language'] ?? 'en',
                ],
                [
                    'organization_id' => $account->organization_id,
                    'provider_template_id' => $tmplData['id'] ?? null,
                    'category' => strtoupper($tmplData['category'] ?? 'MARKETING'),
                    'status' => strtolower($tmplData['status'] ?? 'approved'),
                    'body' => $tmplData['body'] ?? '',
                    'header_type' => $tmplData['header_type'] ?? null,
                    'header_content' => $tmplData['header_content'] ?? null,
                    'footer' => $tmplData['footer'] ?? null,
                    'buttons' => $tmplData['buttons'] ?? [],
                    'variables' => $tmplData['variables'] ?? [],
                    'provider_payload' => $tmplData['raw'] ?? $tmplData,
                ]
            );

            if ($template->wasRecentlyCreated) {
                $created++;
            } else {
                $updated++;
            }
        }

        return [
            'total' => count($remoteTemplates),
            'created' => $created,
            'updated' => $updated,
        ];
    }

    /**
     * Submit a new template to the provider and keep a local record of it.
     *
     * Rejected before it leaves if it breaks one of Meta's rules, and refused
     * if this account already has a template of that name and language, since
     * Meta would only reject the duplicate after a delay.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function submit(MarketingWhatsAppAccount $account, array $data, ?User $by = null): MarketingWhatsAppTemplate
    {
        $data['language'] = $data['language'] ?? 'en';

        $errors = TemplateDefinition::errors($data);

        if ($errors === [] && MarketingWhatsAppTemplate::query()
            ->where('whatsapp_account_id', $account->id)
            ->where('name', $data['name'])
            ->where('language', $data['language'])
            ->exists()) {
            $errors['name'] = 'This number already has a template with that name and language.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $buttons = array_values(array_filter(array_map('trim', (array) ($data['buttons'] ?? [])), fn ($label) => $label !== ''));
        $examples = array_values(array_filter(array_map('trim', (array) ($data['examples'] ?? [])), fn ($value) => $value !== ''));

        try {
            $result = $this->whatsappManager->driver($account->provider)->createTemplate($account, [
                'name' => $data['name'],
                'language' => $data['language'],
                'category' => $data['category'],
                'header' => trim((string) ($data['header'] ?? '')) ?: null,
                'body' => trim($data['body']),
                'footer' => trim((string) ($data['footer'] ?? '')) ?: null,
                'buttons' => $buttons,
                'examples' => $examples,
            ]);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['body' => $e->getMessage()]);
        }

        $count = TemplateDefinition::variableCount($data['body']) ?? 0;

        return MarketingWhatsAppTemplate::create([
            'organization_id' => $account->organization_id,
            'whatsapp_account_id' => $account->id,
            'provider_template_id' => $result['id'],
            'name' => $data['name'],
            'language' => $data['language'],
            'category' => strtoupper($data['category']),
            'status' => $result['status'],
            'body' => trim($data['body']),
            'header_type' => trim((string) ($data['header'] ?? '')) !== '' ? 'text' : null,
            'header_content' => trim((string) ($data['header'] ?? '')) ?: null,
            'footer' => trim((string) ($data['footer'] ?? '')) ?: null,
            'buttons' => array_map(fn ($label) => ['type' => 'QUICK_REPLY', 'text' => $label], $buttons),
            'variables' => $count > 0 ? array_map('strval', range(1, $count)) : [],
            'created_by_user_id' => $by?->id,
            'updated_by_user_id' => $by?->id,
        ]);
    }

    /**
     * Remove a template at the provider and locally.
     *
     * Meta removes every language of a name together, so the local copies of
     * that name on this account go with it.
     */
    public function delete(MarketingWhatsAppTemplate $template): void
    {
        $account = $template->whatsappAccount;

        if ($account) {
            $this->whatsappManager->driver($account->provider)->deleteTemplate($account, $template->name);
        }

        MarketingWhatsAppTemplate::query()
            ->where('whatsapp_account_id', $template->whatsapp_account_id)
            ->where('name', $template->name)
            ->delete();
    }

    /**
     * Get sendable approved templates for an account.
     */
    public function getApprovedTemplates(MarketingWhatsAppAccount $account)
    {
        return MarketingWhatsAppTemplate::query()
            ->where('whatsapp_account_id', $account->id)
            ->approved()
            ->orderBy('name')
            ->get();
    }
}
