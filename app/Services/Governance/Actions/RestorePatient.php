<?php

namespace App\Services\Governance\Actions;

use App\ClinicPermission;
use App\Models\DeletionRequest;
use App\Models\Patient;
use App\Models\User;
use App\PatientStatus;
use DomainException;
use Illuminate\Database\Eloquent\Model;

/**
 * Bringing a deleted patient back (`DeletePatient` undone). The record and its
 * history were never erased, so it returns to the directory and search as it
 * was. What deleting stopped stays stopped: cancelled bookings, closed
 * follow-ups and skipped messages are not brought back.
 */
class RestorePatient extends BaseGovernedAction
{
    public function key(): string
    {
        return 'patient.restore';
    }

    public function label(): string
    {
        return 'Restore patient';
    }

    public function targetType(): string
    {
        return 'patient';
    }

    public function requestPermission(): ClinicPermission
    {
        return ClinicPermission::PatientEdit;
    }

    public function find(int $clinicId, int $targetId): ?Model
    {
        return Patient::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)->whereKey($targetId)->first();
    }

    public function describe(Model $target): array
    {
        /** @var Patient $target */
        return [
            'label' => trim("Patient {$target->full_name}".($target->uhid ? " ({$target->uhid})" : '')),
            'patient_id' => $target->id,
            'branch_id' => null,
        ];
    }

    public function fingerprint(Model $target): string
    {
        /** @var Patient $target */
        return $this->hash([$target->id, $target->status?->value]);
    }

    public function assertActionable(Model $target): void
    {
        /** @var Patient $target */
        if ($target->status !== PatientStatus::Deleted) {
            throw new DomainException('This patient is not deleted.');
        }
    }

    public function execute(Model $target, DeletionRequest $request, User $actor): void
    {
        /** @var Patient $target */
        $target->forceFill(['status' => PatientStatus::Active])->save();

        $this->timeline($request, 'patient_restored');
    }
}
