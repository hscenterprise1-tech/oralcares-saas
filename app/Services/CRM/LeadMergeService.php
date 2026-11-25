<?php

namespace App\Services\CRM;

use App\ActivityType;
use App\Models\Lead;
use App\Models\User;
use App\Services\Security\SecurityAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Folds a duplicate deal into the one being kept.
 *
 * Only a deal with no commercial footprint can be folded away: a quotation,
 * a trial or a customer account on the duplicate would have to be re-pointed
 * across invoices, payments and a live clinic, and a mistake there moves
 * money. Those deals are refused with the reason, and the person merges the
 * other way round or resolves the paperwork first.
 */
class LeadMergeService
{
    /** Tables that hold a plain `lead_id` and move across untouched. */
    private const SIMPLE_REFERENCES = [
        'demos' => 'lead_id',
        'contacts' => 'lead_id',
        'lead_call_logs' => 'lead_id',
        'lead_email_threads' => 'lead_id',
        'marketing_whatsapp_conversations' => 'crm_lead_id',
        'marketing_automation_events' => 'lead_id',
        'marketing_automation_executions' => 'lead_id',
    ];

    /** Fields a blank on the kept deal takes from the duplicate. */
    private const FILLABLE_FROM_DUPLICATE = [
        'contact_name', 'email', 'phone', 'address', 'city', 'state', 'country', 'postal_code',
        'marketing_contact_id', 'organization_type', 'assigned_user_id',
    ];

    public function __construct(protected SecurityAudit $audit) {}

    /**
     * Why this deal cannot be folded away, or an empty list when it can.
     *
     * @return list<string>
     */
    public function blockers(Lead $duplicate): array
    {
        $blockers = [];

        if ($duplicate->quotations()->exists()) {
            $blockers[] = 'it has quotations';
        }
        if ($duplicate->trials()->exists()) {
            $blockers[] = 'it has a trial';
        }
        if ($duplicate->customer_organization_id) {
            $blockers[] = 'it is already a customer';
        }
        if ($duplicate->commercialDocuments()->exists() || $duplicate->payments()->exists()) {
            $blockers[] = 'it has invoices or payments';
        }

        return $blockers;
    }

    /**
     * @throws ValidationException
     */
    public function merge(Lead $keep, Lead $duplicate, ?User $actor = null): Lead
    {
        if ($keep->is($duplicate)) {
            throw ValidationException::withMessages(['merge_lead_id' => 'Pick a different deal to merge in.']);
        }

        if ($keep->organization_id !== $duplicate->organization_id) {
            throw ValidationException::withMessages(['merge_lead_id' => 'These deals belong to different organisations.']);
        }

        return DB::transaction(function () use ($keep, $duplicate, $actor) {
            $keep = Lead::query()->lockForUpdate()->findOrFail($keep->id);
            $duplicate = Lead::query()->lockForUpdate()->findOrFail($duplicate->id);

            if ($blockers = $this->blockers($duplicate)) {
                throw ValidationException::withMessages([
                    'merge_lead_id' => "{$duplicate->company_name} cannot be merged away because ".implode(' and ', $blockers).'. Merge the other way round, or settle that first.',
                ]);
            }

            foreach (self::SIMPLE_REFERENCES as $table => $column) {
                DB::table($table)->where($column, $duplicate->id)->update([$column => $keep->id]);
            }

            foreach ([['activities', 'subject'], ['tasks', 'taskable'], ['crm_documents', 'documentable']] as [$table, $morph]) {
                DB::table($table)->where("{$morph}_type", $duplicate->getMorphClass())->where("{$morph}_id", $duplicate->id)
                    ->update(["{$morph}_id" => $keep->id]);
            }

            foreach (self::FILLABLE_FROM_DUPLICATE as $field) {
                if (blank($keep->{$field}) && filled($duplicate->{$field})) {
                    $keep->{$field} = $duplicate->{$field};
                }
            }
            $keep->save();

            $keep->activities()->create([
                'user_id' => $actor?->id,
                'type' => ActivityType::SystemUpdate,
                'description' => "Merged duplicate deal \"{$duplicate->company_name}\" into this one.",
                'properties' => ['merged_lead_id' => $duplicate->id, 'merged_company_name' => $duplicate->company_name],
            ]);

            $duplicateId = $duplicate->id;
            $duplicateName = $duplicate->company_name;
            $duplicate->delete();

            $this->audit->record('crm.leads_merged', $keep, [
                'kept_lead_id' => $keep->id,
                'merged_lead_id' => $duplicateId,
                'merged_company_name' => $duplicateName,
            ]);

            return $keep->fresh();
        });
    }
}
