<?php

namespace App\Services\Governance\Actions;

use App\ClinicPermission;
use App\Models\DeletionRequest;
use App\Models\Patient;
use App\Models\User;
use App\PatientStatus;
use App\Services\Patient\PatientMergeReversal;
use DomainException;
use Illuminate\Database\Eloquent\Model;

/**
 * Undoing a merge. The target is the record the merge closed. Staff with
 * `patient.merge` may ask; only the owner decides (or acts directly in Owner
 * Mode). Refused once anything new has been recorded on the kept record.
 */
class UnmergePatient extends BaseGovernedAction
{
    public function __construct(protected PatientMergeReversal $reversal) {}

    public function key(): string
    {
        return 'patient.unmerge';
    }

    public function label(): string
    {
        return 'Undo patient merge';
    }

    public function targetType(): string
    {
        return 'patient';
    }

    public function requestPermission(): ClinicPermission
    {
        return ClinicPermission::PatientMerge;
    }

    public function find(int $clinicId, int $targetId): ?Model
    {
        return Patient::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)->whereKey($targetId)->first();
    }

    public function describe(Model $target): array
    {
        /** @var Patient $target */
        return [
            'label' => trim("Separate {$target->full_name}".($target->uhid ? " ({$target->uhid})" : '')),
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
        $merge = $target->status === PatientStatus::Merged ? $this->reversal->mergeOf($target) : null;
        if (! $merge) {
            throw new DomainException('This record is not merged.');
        }
        if ($blockers = $this->reversal->blockers($merge)) {
            throw new DomainException(implode(' ', $blockers));
        }
    }

    public function execute(Model $target, DeletionRequest $request, User $actor): void
    {
        /** @var Patient $target */
        $merge = $this->reversal->mergeOf($target) ?? throw new DomainException('This record is not merged.');
        $this->reversal->undo($merge, $actor);
    }
}
