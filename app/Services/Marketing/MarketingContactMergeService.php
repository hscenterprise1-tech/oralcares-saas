<?php

namespace App\Services\Marketing;

use App\Models\MarketingContact;
use App\Services\Security\SecurityAudit;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Folds a duplicate marketing contact into the one being kept.
 *
 * Everything that pointed at the duplicate — conversations, messages, campaign
 * history, automation runs, CRM deals — is moved across, so nothing is lost.
 * Compliance never loosens: if either record is opted out or suppressed, the
 * survivor ends up with the stricter status.
 */
class MarketingContactMergeService
{
    private const SEVERITY = ['active' => 0, 'opted_out' => 1, 'suppressed' => 2];

    /** Tables with a nullable contact reference that simply moves across. */
    private const SIMPLE_REFERENCES = [
        'marketing_whatsapp_conversations' => 'contact_id',
        'marketing_whatsapp_messages' => 'contact_id',
        'marketing_automation_events' => 'contact_id',
        'marketing_automation_executions' => 'contact_id',
        'marketing_contact_suppression_logs' => 'contact_id',
        'leads' => 'marketing_contact_id',
    ];

    public function __construct(protected SecurityAudit $audit) {}

    /**
     * @throws InvalidArgumentException
     */
    public function merge(MarketingContact $keep, MarketingContact $duplicate): MarketingContact
    {
        if ($keep->is($duplicate)) {
            throw new InvalidArgumentException('Pick a different contact to merge in.');
        }

        if ($keep->organization_id !== $duplicate->organization_id) {
            throw new InvalidArgumentException('These contacts belong to different organisations.');
        }

        return DB::transaction(function () use ($keep, $duplicate) {
            $keep = MarketingContact::query()->lockForUpdate()->findOrFail($keep->id);
            $duplicate = MarketingContact::query()->lockForUpdate()->findOrFail($duplicate->id);

            $this->moveReferences($keep, $duplicate);
            $this->mergeFields($keep, $duplicate);
            $keep->tags()->syncWithoutDetaching($duplicate->tags()->pluck('marketing_tags.id')->all());

            $duplicateId = $duplicate->id;
            $duplicatePhone = $duplicate->normalized_phone;
            $duplicate->delete();

            $this->audit->record('marketing.contacts_merged', $keep, [
                'kept_contact_id' => $keep->id,
                'merged_contact_id' => $duplicateId,
                'merged_phone' => $duplicatePhone,
            ]);

            return $keep->fresh();
        });
    }

    protected function moveReferences(MarketingContact $keep, MarketingContact $duplicate): void
    {
        foreach (self::SIMPLE_REFERENCES as $table => $column) {
            DB::table($table)->where($column, $duplicate->id)->update([$column => $keep->id]);
        }

        /* A contact can be a recipient of a campaign once, so a campaign both were in keeps the survivor's row. */
        DB::table('marketing_campaign_recipients')
            ->where('contact_id', $duplicate->id)
            ->whereIn('campaign_id', DB::table('marketing_campaign_recipients')->where('contact_id', $keep->id)->select('campaign_id'))
            ->delete();
        DB::table('marketing_campaign_recipients')->where('contact_id', $duplicate->id)->update(['contact_id' => $keep->id]);

        /* Likewise one row per contact per import batch. */
        DB::table('marketing_contact_import_rows')
            ->where('contact_id', $duplicate->id)
            ->whereIn('import_id', DB::table('marketing_contact_import_rows')->where('contact_id', $keep->id)->select('import_id'))
            ->delete();
        DB::table('marketing_contact_import_rows')->where('contact_id', $duplicate->id)->update(['contact_id' => $keep->id]);
    }

    protected function mergeFields(MarketingContact $keep, MarketingContact $duplicate): void
    {
        foreach (['organization', 'city', 'state', 'area', 'consent_source', 'consent_recorded_at', 'consent_recorded_by'] as $field) {
            if (blank($keep->{$field}) && filled($duplicate->{$field})) {
                $keep->{$field} = $duplicate->{$field};
            }
        }

        $keepRank = self::SEVERITY[$keep->marketing_status] ?? 0;
        $duplicateRank = self::SEVERITY[$duplicate->marketing_status] ?? 0;

        if ($duplicateRank > $keepRank) {
            $keep->marketing_status = $duplicate->marketing_status;
            $keep->suppression_reason = $duplicate->suppression_reason;
            $keep->suppression_source = $duplicate->suppression_source;
            $keep->status_changed_at = $duplicate->status_changed_at;
        }

        $keep->save();
    }
}
