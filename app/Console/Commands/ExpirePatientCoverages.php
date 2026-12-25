<?php

namespace App\Console\Commands;

use App\Models\PatientCoverage;
use App\Services\Patient\PatientReach;
use App\Services\Security\SecurityAudit;
use Illuminate\Console\Command;

/**
 * Closes covers whose time is over and records it. Access ends at the stated
 * moment whether or not this has run (`PatientCoverage::running`); this only
 * writes it down.
 */
class ExpirePatientCoverages extends Command
{
    protected $signature = 'patient-coverage:expire';

    protected $description = 'Mark doctor covers whose time is over as expired, and audit it';

    public function handle(SecurityAudit $audit): int
    {
        if (! PatientReach::coverageReady()) {
            return self::SUCCESS;
        }
        PatientCoverage::query()->withoutGlobalScopes()->where('status', PatientCoverage::ACTIVE)->where('expires_at', '<=', now())
            ->chunkById(200, function ($covers) use ($audit): void {
                foreach ($covers as $cover) {
                    $cover->update(['status' => PatientCoverage::EXPIRED]);
                    $audit->record('patient.coverage_expired', null, [
                        'coverage_id' => $cover->id,
                        'patient_id' => $cover->patient_id,
                        'covering_doctor_id' => $cover->covering_doctor_id,
                    ], ['clinic_id' => $cover->clinic_id, 'actor_user_id' => null, 'branch_id' => null]);
                }
            });

        return self::SUCCESS;
    }
}
