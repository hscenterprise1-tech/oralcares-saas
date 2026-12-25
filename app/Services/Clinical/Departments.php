<?php

namespace App\Services\Clinical;

use App\ClinicPermission;
use App\Models\Clinic;

/**
 * How a clinic gets its X-ray, diagnostic lab and dental lab work done. The orders are the same in every mode; the mode only says
 * who works them: a department of the clinic's own (its members see a work list), the doctor, an outside provider, or nobody.
 */
class Departments
{
    public const IMAGING = 'imaging';

    public const LAB = 'lab';

    public const DENTAL_LAB = 'dental_lab';

    public const INTERNAL = 'internal';

    public const DOCTOR = 'doctor';

    public const EXTERNAL = 'external';

    public const NONE = 'none';

    public const MODES = [
        self::INTERNAL => 'Our own department',
        self::DOCTOR => 'The doctor does it',
        self::EXTERNAL => 'An outside provider',
        self::NONE => 'Not available',
    ];

    /** @var array<string, array{label: string, permission: ClinicPermission}> */
    public const ALL = [
        self::IMAGING => ['label' => 'X-ray and imaging', 'permission' => ClinicPermission::ImagingManage],
        self::LAB => ['label' => 'Diagnostic lab', 'permission' => ClinicPermission::DiagnosticsManage],
        self::DENTAL_LAB => ['label' => 'Dental lab', 'permission' => ClinicPermission::DentalLabManage],
    ];

    /**
     * A clinic that has chosen nothing keeps working as before: the doctor does it.
     *
     * @return array<string, array{mode: string, provider: ?string}>
     */
    public function for(Clinic $clinic): array
    {
        $saved = Clinic::query()->whereKey($clinic->id)->first(['id', 'staff_config'])?->staff_config['departments'] ?? [];

        return collect(self::ALL)->map(function (array $department, string $key) use ($saved) {
            $value = $saved[$key] ?? [];

            return ['mode' => array_key_exists($value['mode'] ?? '', self::MODES) ? $value['mode'] : self::DOCTOR, 'provider' => ($value['provider'] ?? null) ?: null];
        })->all();
    }

    public function mode(Clinic $clinic, string $key): string
    {
        return $this->for($clinic)[$key]['mode'];
    }

    public function provider(Clinic $clinic, string $key): ?string
    {
        $department = $this->for($clinic)[$key];

        return $department['mode'] === self::EXTERNAL ? $department['provider'] : null;
    }

    public function set(Clinic $clinic, string $key, string $mode, ?string $provider): void
    {
        $fresh = Clinic::query()->findOrFail($clinic->id);
        $config = $fresh->staff_config ?? [];
        $config['departments'][$key] = ['mode' => $mode, 'provider' => $mode === self::EXTERNAL ? $provider : null];
        $fresh->forceFill(['staff_config' => $config])->save();
    }

    /** The department that works an order line of this category, or null when none does (a referral, a note). */
    public static function ofCategory(string $category): ?string
    {
        return ['imaging' => self::IMAGING, 'lab' => self::LAB][$category] ?? null;
    }
}
