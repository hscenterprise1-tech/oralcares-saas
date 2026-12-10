<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A role the clinic's owner made for their own clinic (a nurse, an accountant).
 * Written and read through `ClinicCustomAccess` only.
 */
class ClinicCustomRole extends Model
{
    protected $fillable = ['clinic_id', 'name', 'template', 'created_by'];

    /** @return HasMany<ClinicCustomRolePermission, $this> */
    public function permissions(): HasMany
    {
        return $this->hasMany(ClinicCustomRolePermission::class);
    }

    /** @return BelongsToMany<ClinicMembership, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(ClinicMembership::class, 'clinic_member_custom_roles');
    }
}
