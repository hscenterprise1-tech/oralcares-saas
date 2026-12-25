<?php

namespace App\Services\Patient;

use App\BillingStatus;
use App\ClinicPermission;
use App\Models\Patient;
use App\Models\PatientBilling;
use App\Models\PatientFamilyLink;
use App\Models\User;
use App\PatientStatus;
use App\Services\Security\SecurityAudit;
use DomainException;

/**
 * A patient's family at the same clinic: who they are, what each still owes,
 * and joining or separating two records. Merged and deleted records are not
 * shown.
 */
class PatientFamily
{
    public function __construct(protected SecurityAudit $audit) {}

    /**
     * @return list<array{link_id: int, patient_id: int, name: string, uhid: string|null, relation: string, due: float|null, url: string}>
     */
    public function members(Patient $patient, User $viewer): array
    {
        $links = PatientFamilyLink::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)
            ->where(fn ($q) => $q->where('patient_id', $patient->id)->orWhere('relative_patient_id', $patient->id))
            ->orderBy('id')->get();
        if ($links->isEmpty()) {
            return [];
        }

        $otherIds = $links->map(fn (PatientFamilyLink $link) => $link->patient_id === $patient->id ? $link->relative_patient_id : $link->patient_id);
        $others = Patient::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->whereIn('id', $otherIds)
            ->whereIn('status', PatientStatus::working())->get()->keyBy('id');

        $dues = $viewer->hasClinicPermission(ClinicPermission::BillingView)
            ? PatientBilling::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->whereIn('patient_id', $others->keys())
                ->whereIn('status', [BillingStatus::Pending->value, BillingStatus::PartiallyPaid->value])
                ->groupBy('patient_id')->selectRaw('patient_id, sum(outstanding_balance) as due')->toBase()->pluck('due', 'patient_id')
            : null;

        // Being related opens nobody's record: a relative is named only to whoever may open that patient.
        $access = app(PatientBranchAccess::class);

        return $links->map(function (PatientFamilyLink $link) use ($patient, $others, $dues, $access) {
            $fromPatient = $link->patient_id === $patient->id;
            $other = $others->get($fromPatient ? $link->relative_patient_id : $link->patient_id);
            if ($other === null) {
                return null;
            }
            $relation = $fromPatient ? $link->relation : (PatientFamilyLink::RELATIONS[$link->relation] ?? 'other');

            if (! $access->allows($other)) {
                return ['link_id' => $link->id, 'patient_id' => null, 'name' => null, 'uhid' => null, 'relation' => PatientFamilyLink::LABELS[$relation] ?? PatientFamilyLink::LABELS['other'], 'due' => null, 'url' => null];
            }

            return [
                'link_id' => $link->id,
                'patient_id' => $other->id,
                'name' => $other->full_name,
                'uhid' => $other->uhid,
                'relation' => PatientFamilyLink::LABELS[$relation] ?? PatientFamilyLink::LABELS['other'],
                'due' => $dues === null ? null : round((float) ($dues[$other->id] ?? 0), 2),
                'url' => route('clinic.patients.show', $other->id),
            ];
        })->filter()->values()->all();
    }

    /**
     * @throws DomainException
     */
    public function link(Patient $patient, Patient $relative, string $relation, User $by): PatientFamilyLink
    {
        if ($patient->id === $relative->id) {
            throw new DomainException('Choose another patient, not this one.');
        }
        if ($patient->clinic_id !== $relative->clinic_id || ! in_array($relative->status?->value, PatientStatus::working(), true)) {
            throw new DomainException('That patient record cannot be added.');
        }
        $exists = PatientFamilyLink::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)
            ->where(fn ($q) => $q->where(['patient_id' => $patient->id, 'relative_patient_id' => $relative->id])
                ->orWhere(fn ($other) => $other->where(['patient_id' => $relative->id, 'relative_patient_id' => $patient->id])))
            ->exists();
        if ($exists) {
            throw new DomainException("{$relative->full_name} is already in this family.");
        }

        $link = PatientFamilyLink::create([
            'clinic_id' => $patient->clinic_id,
            'patient_id' => $patient->id,
            'relative_patient_id' => $relative->id,
            'relation' => $relation,
            'created_by' => $by->id,
        ]);
        $this->audit->record('patient.family_linked', $patient, ['relative_patient_id' => $relative->id]);

        return $link;
    }

    public function unlink(Patient $patient, PatientFamilyLink $link): void
    {
        $link->delete();
        $this->audit->record('patient.family_unlinked', $patient, ['link_id' => $link->id]);
    }
}
