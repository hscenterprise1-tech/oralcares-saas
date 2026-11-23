<?php

namespace App\Services\Marketing;

use App\Models\MarketingAutomation;
use InvalidArgumentException;

/**
 * Ready-made automations for the two things nearly everyone wants.
 *
 * The engine could already turn a button tap into a lead or a suppression, but
 * only after someone built that automation by hand, so on a fresh account
 * nothing happened when a client replied "Interested". These are the recipes
 * for that, written once and installed with one click.
 *
 * They match on the button's label rather than an id: a tap on a template
 * button reports the label, and the comparison ignores case, so "Interested"
 * and "interested" both count. They match the whole label, never part of it —
 * "Not interested" contains "interested" and must not make a lead.
 */
class MarketingAutomationRecipes
{
    public function __construct(protected MarketingAutomationDefinitionValidator $validator) {}

    /**
     * @return array<string, array{name: string, summary: string, trigger: string, label: string, action: string}>
     */
    public function all(): array
    {
        return [
            'interested_creates_lead' => [
                'name' => 'Interested reply → create a CRM lead',
                'summary' => 'When someone taps "Interested" on a message you sent, a lead is created and given to the rep who owns the conversation.',
                'trigger' => 'whatsapp.button_reply',
                'label' => 'Interested',
                'action' => 'create_lead',
            ],
            'not_interested_suppresses' => [
                'name' => 'Not interested reply → stop messaging them',
                'summary' => 'When someone taps "Not interested", they are suppressed and no campaign will message them again.',
                'trigger' => 'whatsapp.button_reply',
                'label' => 'Not interested',
                'action' => 'suppress_contact',
            ],
        ];
    }

    /**
     * Which recipes this organisation already has, keyed by recipe, with the automation's status.
     *
     * @return array<string, string>
     */
    public function installed(?int $organizationId): array
    {
        $names = collect($this->all())->mapWithKeys(fn (array $recipe, string $key) => [$recipe['name'] => $key]);

        return MarketingAutomation::query()
            ->when($organizationId, fn ($query) => $query->where('organization_id', $organizationId))
            ->whereIn('name', $names->keys())
            ->where('status', '!=', 'archived')
            ->get(['name', 'status'])
            ->mapWithKeys(fn (MarketingAutomation $automation) => [$names[$automation->name] => $automation->status])
            ->all();
    }

    /**
     * Create the recipe and switch it on. Asking again returns the one that exists.
     *
     * @throws InvalidArgumentException For a recipe that does not exist, or one the engine would refuse.
     */
    public function install(?int $organizationId, string $key, ?int $userId = null): MarketingAutomation
    {
        $recipe = $this->all()[$key] ?? throw new InvalidArgumentException('There is no such recipe.');

        $existing = MarketingAutomation::query()
            ->when($organizationId, fn ($query) => $query->where('organization_id', $organizationId))
            ->where('name', $recipe['name'])
            ->where('status', '!=', 'archived')
            ->first();

        if ($existing) {
            return $existing;
        }

        $definition = [
            'version' => 1,
            'trigger' => ['type' => $recipe['trigger']],
            'steps' => [
                [
                    'id' => 's1',
                    'type' => 'condition',
                    'conditions' => [
                        'match' => 'all',
                        'rules' => [['field' => 'event.button_title', 'operator' => 'is', 'value' => $recipe['label']]],
                    ],
                ],
                ['id' => 's2', 'type' => $recipe['action']],
            ],
        ];

        $errors = $this->validator->validate($definition, $organizationId);

        if ($errors !== []) {
            throw new InvalidArgumentException($errors[0]);
        }

        return MarketingAutomation::create([
            'organization_id' => $organizationId,
            'name' => $recipe['name'],
            'description' => $recipe['summary'],
            'status' => 'active',
            'activated_at' => now(),
            'trigger_type' => $recipe['trigger'],
            'definition' => $definition,
            'created_by_user_id' => $userId,
        ]);
    }
}
