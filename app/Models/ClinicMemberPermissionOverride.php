<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What the owner allowed or denied one login, over what its roles give.
 * Written and read through `ClinicCustomAccess` only.
 */
class ClinicMemberPermissionOverride extends Model
{
    protected $fillable = ['clinic_membership_id', 'permission', 'granted', 'set_by'];

    protected function casts(): array
    {
        return ['granted' => 'boolean'];
    }
}
