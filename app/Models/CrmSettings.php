<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How the sales side behaves for one organisation. A blank figure means "use
 * the built-in default" (config/crm.php), so a fresh install works untouched.
 */
class CrmSettings extends Model
{
    protected $table = 'crm_settings';

    protected $fillable = [
        'organization_id',
        'stale_lead_days',
        'discount_approval_enabled',
        'discount_approval_percent',
        'trial_default_days',
        'trial_max_days',
        'remind_clients_of_demos',
        'send_rep_daily_agenda',
        'ask_demo_feedback',
        'welcome_new_leads',
        'chase_uncontacted_leads',
        'nudge_quotations',
        'send_manager_digest',
        'archive_cold_leads',
        'read_whatsapp_addresses',
    ];

    protected function casts(): array
    {
        return [
            'stale_lead_days' => 'integer',
            'discount_approval_enabled' => 'boolean',
            'discount_approval_percent' => 'float',
            'trial_default_days' => 'integer',
            'trial_max_days' => 'integer',
            'remind_clients_of_demos' => 'boolean',
            'send_rep_daily_agenda' => 'boolean',
            'ask_demo_feedback' => 'boolean',
            'welcome_new_leads' => 'boolean',
            'chase_uncontacted_leads' => 'boolean',
            'nudge_quotations' => 'boolean',
            'send_manager_digest' => 'boolean',
            'archive_cold_leads' => 'boolean',
            'read_whatsapp_addresses' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
