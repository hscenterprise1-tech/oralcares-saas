<?php

namespace App\Services\Staff;

use App\BranchStatus;
use App\Models\Branch;
use App\Models\Clinic;

/**
 * Whether a doctor placed at no branch yet still shows at every branch.
 *
 * A clinic with one active branch keeps that reading (a new hire is usable at once). Once a clinic has two
 * or more active branches a doctor must be placed to appear at a branch, so a branch's desk, booking and
 * patient pages list only the doctors assigned to it.
 */
class BranchPlacement
{
    public function unplacedShowEverywhere(Clinic|int $clinic): bool
    {
        $clinicId = $clinic instanceof Clinic ? $clinic->id : $clinic;

        return Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)->where('status', BranchStatus::Active->value)->count() < 2;
    }
}
