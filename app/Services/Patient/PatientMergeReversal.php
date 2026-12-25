<?php

namespace App\Services\Patient;

use App\Models\Patient;
use App\Models\PatientMerge;
use App\Models\PatientTimelineEvent;
use App\Models\User;
use App\PatientStatus;
use App\Services\Security\SecurityAudit;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Undoing a merge (governed action `patient.unmerge`): the rows the merge
 * moved go back to the record it closed, and that record is current again.
 *
 * Only while nothing new has been recorded on the kept record since the
 * merge. After that, which of the two people a new visit or bill belongs to
 * is not something the system can know, so it is refused rather than guessed.
 * What a merge combined stays combined on the kept record (medical history
 * lists, branch activity), and family links it removed are not rebuilt.
 */
class PatientMergeReversal
{
    /** Written by the system around a merge, not new care or money. */
    private const NOT_NEW_RECORDS = ['patient_timeline_events', 'clinic_whatsapp_messages'];

    public function __construct(protected SecurityAudit $audit) {}

    /** Undoing needs its migration; until it has run it is simply not offered. */
    public static function ready(): bool
    {
        static $ready = [];
        $connection = DB::getDefaultConnection().':'.spl_object_id(app());

        return $ready[$connection] ??= Schema::hasColumn('patient_merges', 'reverted_at');
    }

    /** The merge that closed this record and is still in force. */
    public function mergeOf(Patient $source): ?PatientMerge
    {
        return PatientMerge::query()->withoutGlobalScopes()->where('clinic_id', $source->clinic_id)->where('source_patient_id', $source->id)
            ->when(self::ready(), fn ($query) => $query->whereNull('reverted_at'))->latest('id')->first();
    }

    /**
     * Why this merge cannot be undone; empty when it can.
     *
     * @return list<string>
     */
    public function blockers(PatientMerge $merge): array
    {
        if (! self::ready()) {
            return ['Undoing a merge is not switched on yet.'];
        }
        $source = Patient::query()->withoutGlobalScopes()->find($merge->source_patient_id);
        $survivor = Patient::query()->withoutGlobalScopes()->find($merge->survivor_patient_id);
        if (! $source || ! $survivor || $merge->reverted_at !== null || $source->status !== PatientStatus::Merged) {
            return ['This merge is no longer in force.'];
        }
        if (! in_array($survivor->status?->value, PatientStatus::working(), true)) {
            return ['The record kept has since been merged or deleted. Undo that first.'];
        }

        $blockers = [];
        foreach ([...PatientMergeService::MOVED, 'patient_clinical_entries'] as $table) {
            if (in_array($table, self::NOT_NEW_RECORDS, true) || ! Schema::hasColumn($table, 'created_at')) {
                continue;
            }
            $added = DB::table($table)->where('clinic_id', $merge->clinic_id)->where('patient_id', $survivor->id)
                ->where('created_at', '>', $merge->merged_at)->exists();
            if ($added) {
                $blockers[] = 'New '.str_replace(['patient_', 'clinic_', '_'], ['', '', ' '], $table).' recorded since the merge.';
            }
        }

        return $blockers;
    }

    public function undo(PatientMerge $merge, User $by): void
    {
        DB::transaction(function () use ($merge, $by) {
            $locked = Patient::query()->withoutGlobalScopes()->whereIn('id', [$merge->source_patient_id, $merge->survivor_patient_id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $merge = PatientMerge::query()->withoutGlobalScopes()->whereKey($merge->id)->lockForUpdate()->firstOrFail();
            if ($blockers = $this->blockers($merge)) {
                throw new DomainException(implode(' ', $blockers));
            }
            $source = $locked[$merge->source_patient_id];
            $survivor = $locked[$merge->survivor_patient_id];
            $moved = $merge->moved;

            foreach ($moved as $table => $ids) {
                if (str_contains($table, '.') || $table === 'patient_family_links') {
                    continue;
                }
                foreach (array_chunk($ids, 1000) as $chunk) {
                    DB::table($table)->whereIn('id', $chunk)->where('patient_id', $survivor->id)->update(['patient_id' => $source->id]);
                }
            }
            // A family link names the person on either side.
            foreach (['patient_id', 'relative_patient_id'] as $column) {
                DB::table('patient_family_links')->whereIn('id', $moved['patient_family_links'] ?? [])->where($column, $survivor->id)->update([$column => $source->id]);
            }
            $this->restoreEnrolments($merge->clinic_id, $source, $survivor, $moved['patient_treatments.patient_specialty_id'] ?? []);
            $this->restoreCaseNumbers($merge->conflicts ?? []);

            $source->forceFill(['status' => PatientStatus::Active])->save();
            $merge->forceFill(['reverted_at' => now(), 'reverted_by' => $by->id])->save();

            $entries = app(PatientClinicalEntries::class);
            foreach ([$source, $survivor] as $patient) {
                if (DB::table('patient_clinical_entries')->where('patient_id', $patient->id)->exists()) {
                    $entries->syncDerivedAlerts($patient);
                }
            }

            foreach ([$source, $survivor] as $patient) {
                PatientTimelineEvent::query()->withoutGlobalScopes()->create([
                    'organization_id' => $patient->organization_id,
                    'clinic_id' => $merge->clinic_id,
                    'patient_id' => $patient->id,
                    'actor_id' => $by->id,
                    'event_type' => 'patient_unmerged',
                    'context' => ['merge_id' => $merge->id, 'from_uhid' => $source->uhid, 'kept_uhid' => $survivor->uhid],
                ]);
            }
            $this->audit->record('patient.unmerged', $source, ['merge_id' => $merge->id, 'survivor_patient_id' => $survivor->id], ['clinic_id' => $merge->clinic_id]);
        });
    }

    /** @param  list<int>  $treatments */
    private function restoreEnrolments(int $clinicId, Patient $source, Patient $survivor, array $treatments): void
    {
        if ($treatments === []) {
            return;
        }
        $mine = DB::table('patient_specialties')->where('clinic_id', $clinicId)->where('patient_id', $source->id)->pluck('id', 'clinic_specialty_id');
        foreach (DB::table('patient_specialties')->where('clinic_id', $clinicId)->where('patient_id', $survivor->id)->get(['id', 'clinic_specialty_id']) as $enrolment) {
            if ($mine->has($enrolment->clinic_specialty_id)) {
                DB::table('patient_treatments')->whereIn('id', $treatments)->where('patient_specialty_id', $enrolment->id)
                    ->update(['patient_specialty_id' => $mine[$enrolment->clinic_specialty_id]]);
            }
        }
    }

    /**
     * Visits that were refiled under the kept record's case number go back to the number they had.
     *
     * @param  list<array<string, mixed>>  $conflicts
     */
    private function restoreCaseNumbers(array $conflicts): void
    {
        foreach ($conflicts as $conflict) {
            if (($conflict['table'] ?? null) === 'case_numbers' && ! empty($conflict['visits_refiled'])) {
                DB::table('patient_visits')->whereIn('id', $conflict['visits_refiled'])->update(['case_number_id' => $conflict['other_id']]);
            }
        }
    }
}
