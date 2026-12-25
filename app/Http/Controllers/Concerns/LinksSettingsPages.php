<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Clinic;
use App\Services\ClinicContext;
use App\Services\Patient\ClinicSpecialties;
use App\Services\Physio\PhysioCareSummary;

/**
 * The addresses of the owner's settings pages, for the tabs shown above each
 * one, so a page never builds a path by hand. Physio appears only for a
 * clinic that practises physiotherapy.
 */
trait LinksSettingsPages
{
    /**
     * @return array{profile: string, general: string, patient_form: string, automation: string, consents: string, holidays: string, whatsapp: string, fees: string, branch_payments: string, branch_prices: string, physio: string|null, data: string|null}
     */
    protected function settingsLinks(Clinic $clinic): array
    {
        return [
            'profile' => route('admin.profile.show'),
            'general' => route('admin.settings.index'),
            'patient_form' => route('admin.settings.patient-form'),
            'automation' => route('admin.settings.automation'),
            'consents' => route('admin.consents.index'),
            'departments' => route('admin.settings.departments'),
            'whatsapp' => route('clinic.whatsapp.index'),
            'fees' => route('admin.settings.fees'),
            'branch_payments' => route('admin.settings.branch-payments'),
            'branch_prices' => route('admin.catalog.branch-prices.index'),
            'physio' => app(ClinicSpecialties::class)->active($clinic, PhysioCareSummary::SPECIALTY) !== null ? route('admin.settings.physio') : null,
            'data' => app(ClinicContext::class)->membership()?->is_primary_owner ? route('admin.settings.data') : null,
            'dashboard' => app(ClinicContext::class)->membership()?->is_primary_owner ? route('clinic.dashboard.defaults') : null,
        ];
    }
}
