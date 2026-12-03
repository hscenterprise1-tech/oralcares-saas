<?php

namespace App\Services\CRM;

use App\Models\CrmSettings;
use App\Models\Organization;

/**
 * The one place the CRM reads its tunable behaviour from.
 *
 * Every figure is the organisation's own when they have set one, and the
 * built-in default (config/crm.php) when they have not — so nothing changes
 * for an install that never opens the settings page.
 */
class CrmSettingsService
{
    /** @var array<int, CrmSettings|null> */
    protected array $loaded = [];

    protected ?int $providerId = null;

    protected bool $providerResolved = false;

    protected function organizationId(?int $organizationId): ?int
    {
        if ($organizationId !== null) {
            return $organizationId;
        }

        if (! $this->providerResolved) {
            $this->providerId = Organization::provider()?->id;
            $this->providerResolved = true;
        }

        return $this->providerId;
    }

    protected function row(?int $organizationId): ?CrmSettings
    {
        $id = $this->organizationId($organizationId);

        if ($id === null) {
            return null;
        }

        if (! array_key_exists($id, $this->loaded)) {
            $this->loaded[$id] = CrmSettings::query()->where('organization_id', $id)->first();
        }

        return $this->loaded[$id];
    }

    /** Days in one stage before a deal counts as quiet. */
    public function staleLeadDays(?int $organizationId = null): int
    {
        return max(1, (int) ($this->row($organizationId)?->stale_lead_days ?? config('crm.stale_lead_days', 14)));
    }

    /** The discount percentage at which a quotation needs approval, or null when approval is switched off. */
    public function discountApprovalPercent(?int $organizationId = null): ?float
    {
        $row = $this->row($organizationId);

        if ($row && ! $row->discount_approval_enabled) {
            return null;
        }

        $configured = $row?->discount_approval_percent ?? config('crm.quotation_approval_discount_percent');

        return $configured === null || $configured === '' ? null : (float) $configured;
    }

    public function trialDefaultDays(?int $organizationId = null): int
    {
        return max(1, (int) ($this->row($organizationId)?->trial_default_days ?? config('crm.trial_default_days', 14)));
    }

    public function trialMaxDays(?int $organizationId = null): int
    {
        return max($this->trialDefaultDays($organizationId), (int) ($this->row($organizationId)?->trial_max_days ?? config('crm.trial_max_days', 90)));
    }

    public function remindsClientsOfDemos(?int $organizationId = null): bool
    {
        return $this->row($organizationId)?->remind_clients_of_demos ?? true;
    }

    public function sendsRepDailyAgenda(?int $organizationId = null): bool
    {
        return $this->row($organizationId)?->send_rep_daily_agenda ?? true;
    }

    public function asksDemoFeedback(?int $organizationId = null): bool
    {
        return $this->row($organizationId)?->ask_demo_feedback ?? true;
    }

    /** A new enquiry gets a WhatsApp acknowledgement within a minute. */
    public function welcomesNewLeads(?int $organizationId = null): bool
    {
        return $this->row($organizationId)?->welcome_new_leads ?? true;
    }

    /** Owners are pushed, then managers, then given a follow-up cadence, while a lead is still uncontacted. */
    public function chasesUncontactedLeads(?int $organizationId = null): bool
    {
        return $this->row($organizationId)?->chase_uncontacted_leads ?? true;
    }

    /** A quotation nobody has answered is followed up with the client and the rep. */
    public function nudgesQuotations(?int $organizationId = null): bool
    {
        return $this->row($organizationId)?->nudge_quotations ?? true;
    }

    public function sendsManagerDigest(?int $organizationId = null): bool
    {
        return $this->row($organizationId)?->send_manager_digest ?? true;
    }

    /** Closes early-stage leads that have gone silent. Off until someone turns it on. */
    public function archivesColdLeads(?int $organizationId = null): bool
    {
        return $this->row($organizationId)?->archive_cold_leads ?? false;
    }

    /** A WhatsApp reply carrying a clinic address fills it into the deal. */
    public function readsWhatsappAddresses(?int $organizationId = null): bool
    {
        return $this->row($organizationId)?->read_whatsapp_addresses ?? true;
    }

    /**
     * What the settings page edits: the figures in force right now, plus the
     * built-in defaults so a blank field can say what it falls back to.
     *
     * @return array<string, mixed>
     */
    public function forPage(?int $organizationId = null): array
    {
        $row = $this->row($organizationId);

        return [
            'stale_lead_days' => $row?->stale_lead_days,
            'discount_approval_enabled' => $row?->discount_approval_enabled ?? true,
            'discount_approval_percent' => $row?->discount_approval_percent,
            'trial_default_days' => $row?->trial_default_days,
            'trial_max_days' => $row?->trial_max_days,
            'remind_clients_of_demos' => $row?->remind_clients_of_demos ?? true,
            'send_rep_daily_agenda' => $row?->send_rep_daily_agenda ?? true,
            'ask_demo_feedback' => $row?->ask_demo_feedback ?? true,
            'welcome_new_leads' => $row?->welcome_new_leads ?? true,
            'chase_uncontacted_leads' => $row?->chase_uncontacted_leads ?? true,
            'nudge_quotations' => $row?->nudge_quotations ?? true,
            'send_manager_digest' => $row?->send_manager_digest ?? true,
            'archive_cold_leads' => $row?->archive_cold_leads ?? false,
            'read_whatsapp_addresses' => $row?->read_whatsapp_addresses ?? true,
            'defaults' => [
                'stale_lead_days' => (int) config('crm.stale_lead_days', 14),
                'discount_approval_percent' => (float) config('crm.quotation_approval_discount_percent', 5),
                'trial_default_days' => (int) config('crm.trial_default_days', 14),
                'trial_max_days' => (int) config('crm.trial_max_days', 90),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(?int $organizationId, array $data): CrmSettings
    {
        $id = $this->organizationId($organizationId);

        $settings = CrmSettings::query()->updateOrCreate(['organization_id' => $id], $data);
        unset($this->loaded[$id]);

        return $settings;
    }
}
