<?php

namespace App\Services\Marketing;

use App\Models\MarketingWhatsAppAccount;
use App\Models\User;
use Throwable;

class WhatsAppAccountService
{
    public function __construct(
        protected WhatsAppManager $whatsappManager
    ) {}

    /**
     * Create or update WhatsApp account connection for tenant organization.
     *
     * Identified by `phone_number_id` — the number's own identity at Meta,
     * and the value campaigns, templates and conversations are all keyed
     * against. Matching on provider alone meant an organisation only ever had
     * one row per provider: connecting a second number silently overwrote the
     * first, even though the schema, `marketing_campaigns.whatsapp_account_id`
     * and the template account picker all expect several. An explicit `id`
     * still takes precedence, so editing an existing connection — including
     * correcting the number on it — updates that row rather than forking a
     * new one.
     */
    public function saveAccount(?int $orgId, array $data, ?User $user = null): MarketingWhatsAppAccount
    {
        $provider = $data['provider'] ?? 'meta';
        $phoneNumberId = trim($data['phone_number_id'] ?? '');

        $account = MarketingWhatsAppAccount::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('provider', $provider)
            ->when(
                ! empty($data['id']),
                fn ($q) => $q->whereKey($data['id']),
                fn ($q) => $q->where('phone_number_id', $phoneNumberId)
            )
            ->first();

        if (! $account) {
            $account = new MarketingWhatsAppAccount([
                'organization_id' => $orgId,
                'provider' => $provider,
                'created_by_user_id' => $user?->id,
            ]);
        }

        $account->fill([
            'business_account_id' => trim($data['business_account_id'] ?? ''),
            'phone_number_id' => trim($data['phone_number_id'] ?? ''),
            'display_phone_number' => trim($data['display_phone_number'] ?? ''),
            'verified_name' => trim($data['verified_name'] ?? 'OralCares WhatsApp'),
            'updated_by_user_id' => $user?->id,
            'status' => 'connected',
            'connection_status' => 'active',
            'last_connected_at' => now(),
        ]);

        if (! empty($data['purpose'])) {
            $account->purpose = $data['purpose'];
        }

        if (array_key_exists('label', $data)) {
            $account->label = $data['label'] !== null ? trim($data['label']) : null;
        }

        if (! empty($data['access_token'])) {
            $account->access_token = trim($data['access_token']);
        }

        if (! empty($data['webhook_verify_token'])) {
            $account->webhook_verify_token = trim($data['webhook_verify_token']);
        } elseif (empty($account->webhook_verify_token)) {
            $account->webhook_verify_token = 'oralcares_webhook_token';
        }

        $account->save();

        if ($account->wasRecentlyCreated) {
            $this->installStarterAutomations($account, $user);
        }

        return $account;
    }

    /**
     * Switch on the two reply automations the first time an organisation connects a marketing number.
     *
     * Without them a client tapping "Interested" lands in the inbox and nothing
     * else happens, so a fresh account produced no leads until someone found the
     * recipes page. Only the organisation's first marketing number triggers it:
     * a second number, or one reconnected after the recipes were archived on
     * purpose, must not bring them back. A failure here never blocks the
     * connection itself.
     */
    protected function installStarterAutomations(MarketingWhatsAppAccount $account, ?User $user): void
    {
        $isMarketing = ($account->purpose?->value ?? $account->purpose) === 'marketing';

        $hadAnotherMarketingNumber = MarketingWhatsAppAccount::query()
            ->where('organization_id', $account->organization_id)
            ->where('purpose', 'marketing')
            ->whereKeyNot($account->getKey())
            ->exists();

        if (! $isMarketing || $hadAnotherMarketingNumber) {
            return;
        }

        $recipes = app(MarketingAutomationRecipes::class);

        foreach (array_keys($recipes->all()) as $key) {
            try {
                $recipes->install($account->organization_id, $key, $user?->id);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Disconnect WhatsApp account connection.
     */
    public function disconnectAccount(MarketingWhatsAppAccount $account): void
    {
        $account->update([
            'status' => 'disconnected',
            'connection_status' => 'inactive',
        ]);
    }

    /**
     * Record the number's quality rating and daily limit on the account.
     *
     * A failed lookup leaves the last known values alone: an old rating is more
     * useful than a blank one, and it carries the time it was read.
     */
    public function refreshHealth(MarketingWhatsAppAccount $account): bool
    {
        $health = $this->whatsappManager->driver($account->provider)->fetchHealth($account);

        if ($health === null) {
            return false;
        }

        $account->update(['metadata' => array_merge($account->metadata ?? [], [
            'quality_rating' => $health['quality_rating'],
            'messaging_limit' => $health['messaging_limit'],
            'messaging_tier' => $health['messaging_tier'],
            'health_checked_at' => now()->toIso8601String(),
        ])]);

        return true;
    }

    /**
     * Test connection credentials against provider.
     */
    public function testConnection(MarketingWhatsAppAccount $account): bool
    {
        $provider = $this->whatsappManager->driver($account->provider);
        $isOk = $provider->testConnection($account);

        if ($isOk) {
            $account->update([
                'status' => 'connected',
                'last_connected_at' => now(),
            ]);
            $this->refreshHealth($account);
        } else {
            $account->update([
                'status' => 'error',
            ]);
        }

        return $isOk;
    }
}
