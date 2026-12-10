<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClinicCustomRolePermission extends Model
{
    public $timestamps = false;

    protected $fillable = ['clinic_custom_role_id', 'permission'];
}
