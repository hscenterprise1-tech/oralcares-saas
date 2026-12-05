<?php

namespace App\Traits;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Marketing records belong to the company.
 *
 * The owner has no organisation of their own, so what they add would be filed
 * under nobody: staff would not see it, the compliance register and automations
 * would leave it out, and an opt-out could not be written to its history.
 */
trait FiledUnderCompany
{
    protected static function bootFiledUnderCompany(): void
    {
        static::creating(function (Model $model) {
            if ($model->organization_id) {
                return;
            }

            /* A staff member's own organisation wins, whichever order the model's traits boot in. */
            $user = auth()->user();
            $ownOrganizationId = $user instanceof User && ! $user->isMasterAdmin() ? $user->organization_id : null;

            $model->organization_id = $ownOrganizationId ?? Organization::provider()?->id;
        });
    }
}
