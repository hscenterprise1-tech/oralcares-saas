<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Carries today's fees into `clinic_fee_versions`, changing nothing a patient
 * is charged (the fee rules stay off until the owner switches them on).
 *
 * - A doctor's stored fee above 0 becomes new, repeat and follow-up fee rows
 *   at that amount.
 * - A stored fee of exactly 0 becomes the same rows as an explicit enabled
 *   zero (free): a free doctor never turns into one who inherits.
 * - An empty fee (never set) gets no row and inherits.
 * - A saved registration fee becomes a clinic-wide row that is **disabled**:
 *   only the owner activates it and picks its start date.
 *
 * Re-running adds nothing: a scope that already has an open row for a key is
 * skipped.
 */
return new class extends Migration
{
    private const DOCTOR_KEYS = ['consultation_new', 'consultation_repeat', 'consultation_follow_up'];

    public function up(): void
    {
        $now = now();

        $doctors = DB::table('doctor_profiles')->whereNotNull('consultation_fee')->whereNotNull('clinic_employee_id')->get(['clinic_id', 'clinic_employee_id', 'consultation_fee']);
        foreach ($doctors as $doctor) {
            foreach (self::DOCTOR_KEYS as $key) {
                $this->addOnce((int) $doctor->clinic_id, $key, (int) $doctor->clinic_employee_id, (float) $doctor->consultation_fee, true, $now);
            }
        }

        foreach (DB::table('clinics')->get(['id', 'billing_config']) as $clinic) {
            $config = is_string($clinic->billing_config) ? json_decode($clinic->billing_config, true) : (array) $clinic->billing_config;
            if (isset($config['registration_fee']) && is_numeric($config['registration_fee'])) {
                $this->addOnce((int) $clinic->id, 'registration', null, (float) $config['registration_fee'], false, $now);
            }
        }
    }

    public function down(): void
    {
        // Rows are history; the table's own migration drops them.
    }

    private function addOnce(int $clinicId, string $key, ?int $doctorId, float $amount, bool $enabled, $now): void
    {
        $exists = DB::table('clinic_fee_versions')->where('clinic_id', $clinicId)->where('fee_key', $key)
            ->whereNull('branch_id')->where('doctor_id', $doctorId)->whereNull('effective_to')->exists();
        if ($exists) {
            return;
        }
        DB::table('clinic_fee_versions')->insert([
            'clinic_id' => $clinicId, 'branch_id' => null, 'doctor_id' => $doctorId, 'fee_key' => $key,
            'is_enabled' => $enabled, 'amount' => round($amount, 2), 'effective_from' => $now, 'effective_to' => null,
            'created_by' => null, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }
};
