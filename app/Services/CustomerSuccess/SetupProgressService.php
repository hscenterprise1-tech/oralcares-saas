<?php

declare(strict_types=1);

namespace App\Services\CustomerSuccess;

use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\ClinicOperatingHour;
use App\Models\ClinicOwnerInvitation;
use App\Models\LoginHistory;
use App\Models\OnboardingProgress;
use App\Models\OnboardingSession;
use App\Models\OnboardingTemplateStep;
use App\Models\Organization;
use App\Models\PatientVisit;
use App\Models\User;
use App\UserType;
use Illuminate\Support\Collection;

/**
 * Works out how far a customer's setup has got from what the clinic has
 * actually done, so nobody ticks a box by hand.
 *
 * A step once recorded stays recorded, and a live account stays live: later
 * changes never send a working clinic back into setup.
 */
class SetupProgressService
{
    /**
     * The guided-setup sections that prove each checklist step.
     *
     * @var array<string, list<string>>
     */
    private const SECTIONS = [
        'organization_profile' => ['clinic_identity'],
        'branch_setup' => ['primary_branch', 'working_hours'],
        'admin_access' => ['staff_invitations'],
        'department_setup' => ['clinical_resources'],
        'bed_and_theatre_setup' => ['clinical_resources'],
        'lab_setup' => ['clinical_resources'],
        'test_catalogue' => ['services'],
        'sample_workflow' => ['services'],
        'cycle_protocols' => ['services'],
        'therapy_programmes' => ['services'],
        'species_and_species_protocols' => ['services'],
    ];

    /**
     * Bring an account's checklist up to date. True when something changed.
     */
    public function sync(Organization $organization): bool
    {
        $records = OnboardingProgress::query()
            ->with('template.steps')
            ->where('organization_id', $organization->id)
            ->get();

        if ($records->isEmpty()) {
            return false;
        }

        $changed = false;
        $facts = null;

        foreach ($records as $progress) {
            $progress->setRelation('organization', $organization);
            $steps = $progress->steps();
            $keys = $steps->pluck('step_key')->all();
            $recorded = $progress->completed_steps ?? [];

            if ($progress->status === 'completed') {
                /* Live accounts recorded before steps were tracked: make the steps agree, without moving the date it went live. */
                if (array_diff($keys, $recorded) !== []) {
                    $progress->completed_steps = array_values(array_unique([...$recorded, ...$keys]));
                    $progress->timestamps = false;
                    $progress->save();
                    $changed = true;
                }

                continue;
            }

            $facts ??= $this->facts($organization);
            $done = array_values(array_unique([...$recorded, ...$this->proven($steps, $recorded, $facts)]));
            $live = $this->isLive($steps, $done, $facts);

            if ($live) {
                $done = array_values(array_unique([...$done, ...$keys]));
            }

            $next = collect($keys)->first(fn (string $key) => ! in_array($key, $done, true));

            $progress->fill([
                'completed_steps' => $done,
                'current_step' => $next ?? (end($keys) ?: $progress->current_step),
                'status' => match (true) {
                    $live => 'completed',
                    $done !== [] => 'in_progress',
                    default => $progress->status,
                },
            ]);

            /* Saved only on a real change, so the date reads as "last progress". */
            if ($progress->isDirty()) {
                $progress->save();
                $changed = true;
            }
        }

        return $changed;
    }

    /**
     * The steps the clinic's own records show as done.
     *
     * @param  Collection<int, OnboardingTemplateStep>  $steps
     * @param  list<string>  $recorded
     * @param  array{signed_in: bool, guided: bool, finished: bool, sections: list<string>, in_use: bool, has_contact: bool, has_hours: bool, has_staff: bool}  $facts
     * @return list<string>
     */
    private function proven(Collection $steps, array $recorded, array $facts): array
    {
        return $steps->pluck('step_key')
            ->reject(fn (string $key) => in_array($key, $recorded, true))
            ->filter(function (string $key) use ($facts): bool {
                if ($key === 'password_setup') {
                    return $facts['signed_in'];
                }

                if ($key === 'go_live') {
                    return false;
                }

                if ($facts['guided']) {
                    $needed = self::SECTIONS[$key] ?? null;

                    return $needed !== null && array_diff($needed, $facts['sections']) === [];
                }

                /* Clinics set up before the guided setup existed: read what they have. */
                return match ($key) {
                    'organization_profile' => $facts['has_contact'],
                    'branch_setup' => $facts['has_hours'],
                    'admin_access' => $facts['has_staff'],
                    default => false,
                };
            })
            ->values()
            ->all();
    }

    /**
     * A clinic is live once it has finished the guided setup or is seeing
     * patients. One without a guided setup is also live when every required
     * step is done.
     *
     * @param  Collection<int, OnboardingTemplateStep>  $steps
     * @param  list<string>  $done
     * @param  array{signed_in: bool, guided: bool, finished: bool, sections: list<string>, in_use: bool, has_contact: bool, has_hours: bool, has_staff: bool}  $facts
     */
    private function isLive(Collection $steps, array $done, array $facts): bool
    {
        if ($facts['finished'] || $facts['in_use']) {
            return true;
        }

        if ($facts['guided']) {
            return false;
        }

        $required = $steps->where('is_required', true)->pluck('step_key')->reject(fn (string $key) => $key === 'go_live');

        return $required->isNotEmpty() && $required->diff($done)->isEmpty();
    }

    /**
     * @return array{signed_in: bool, guided: bool, finished: bool, sections: list<string>, in_use: bool, has_contact: bool, has_hours: bool, has_staff: bool}
     */
    private function facts(Organization $organization): array
    {
        $clinicIds = Clinic::withoutGlobalScopes()->where('organization_id', $organization->id)->pluck('id');

        /* The administrator is the clinic user who signs in for the account. */
        $adminIds = User::query()
            ->where('organization_id', $organization->id)
            ->where(fn ($query) => $query->where('user_type', UserType::ClinicUser)->orWhere('email', $organization->email))
            ->pluck('id');

        $sessions = OnboardingSession::withoutGlobalScopes()
            ->with(['steps' => fn ($query) => $query->withoutGlobalScopes()])
            ->whereIn('clinic_id', $clinicIds)
            ->where('kind', OnboardingSession::KIND_CLINIC)
            ->get();

        return [
            'signed_in' => $adminIds->isNotEmpty() && (
                User::query()->whereIn('id', $adminIds)->whereNotNull('email_verified_at')->exists()
                || LoginHistory::query()->whereIn('user_id', $adminIds)->where('status', 'success')->exists()
                || ClinicOwnerInvitation::withoutGlobalScopes()->whereIn('clinic_id', $clinicIds)->whereNotNull('accepted_at')->exists()
            ),
            'guided' => $sessions->isNotEmpty(),
            'finished' => $sessions->contains(fn (OnboardingSession $session) => $session->isCompleted()),
            'sections' => $sessions
                ->flatMap(fn (OnboardingSession $session) => $session->steps->filter(fn ($step) => $step->status->isDone())->pluck('step_key'))
                ->unique()
                ->values()
                ->all(),
            'in_use' => PatientVisit::withoutGlobalScopes()->whereIn('clinic_id', $clinicIds)->exists(),
            'has_contact' => Clinic::withoutGlobalScopes()
                ->whereIn('id', $clinicIds)
                ->where(fn ($query) => $query->whereNotNull('contact_phone')->orWhereNotNull('contact_email'))
                ->exists(),
            'has_hours' => ClinicOperatingHour::withoutGlobalScopes()->whereIn('clinic_id', $clinicIds)->where('is_closed', false)->exists(),
            'has_staff' => ClinicEmployee::withoutGlobalScopes()
                ->whereIn('clinic_id', $clinicIds)
                ->whereNotNull('user_id')
                ->whereNotIn('user_id', $adminIds)
                ->exists(),
        ];
    }
}
