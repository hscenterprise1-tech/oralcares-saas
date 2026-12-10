<?php

use App\Models\AllergyMaster;
use App\Models\HealthcareSpecialtyMaster;
use App\Models\User;
use App\UserType;
use Illuminate\Support\Str;

it('gives a new install its administrator and starter pick lists', function () {
    config(['auth.master_admin.password' => Str::password(20)]);

    $this->seed();

    expect(User::where('user_type', UserType::MasterAdmin)->count())->toBe(1)
        ->and(HealthcareSpecialtyMaster::where('is_active', true)->exists())->toBeTrue()
        ->and(AllergyMaster::where('is_active', true)->exists())->toBeTrue();
});
