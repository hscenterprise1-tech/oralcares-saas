<?php

namespace App\Http\Controllers\Clinic\Concerns;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicalProcedure;
use App\Services\ClinicContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * What every appointment screen holds a request to: the active clinic, the working branch and a doctor's own reach.
 */
trait ScopesAppointments
{
    /**
     * @return array{0: Clinic, 1: Branch}
     */
    protected function scope(): array
    {
        $context = app(ClinicContext::class);
        $clinic = $context->clinic() ?? abort(403, 'No active clinic selected.');

        return [$clinic, $context->requireBranch()];
    }

    /** An appointment of another clinic, branch or (for a doctor) another doctor's patient does not exist here. */
    protected function assertOwn(Appointment $appointment, Clinic $clinic, Branch $branch): void
    {
        abort_unless((int) $appointment->clinic_id === $clinic->id && (int) $appointment->branch_id === $branch->id, 404);
        abort_unless(Appointment::withoutGlobalScopes()->whereKey($appointment->id)->withinDoctorReach()->exists(), 404);
    }

    /**
     * The branch's appointments this member may see.
     *
     * @return Builder<Appointment>
     */
    protected function visibleAppointments(Clinic $clinic, Branch $branch): Builder
    {
        return Appointment::withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)->withinDoctorReach();
    }

    /**
     * The services bookable at a branch, with the branch's own duration where it sets one.
     *
     * @return list<array{id: int, name: string, category: string|null, duration_minutes: int|null}>
     */
    protected function services(Clinic $clinic, Branch $branch): array
    {
        return ClinicalProcedure::withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)
            ->where('is_active', true)
            ->with(['prices' => fn ($q) => $q->withoutGlobalScopes()->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $branch->id))])
            ->orderBy('name')
            ->limit(300)
            ->get(['id', 'name', 'category', 'default_duration_minutes'])
            ->reject(fn (ClinicalProcedure $procedure) => $procedure->prices->firstWhere('branch_id', $branch->id)?->is_available === false)
            ->map(fn (ClinicalProcedure $procedure) => [
                'id' => $procedure->id,
                'name' => $procedure->name,
                'category' => $procedure->category,
                'duration_minutes' => $procedure->prices->firstWhere('branch_id', $branch->id)?->duration_minutes
                    ?? $procedure->prices->firstWhere('branch_id', null)?->duration_minutes
                    ?? $procedure->default_duration_minutes,
            ])
            ->values()->all();
    }

    /**
     * @return array{id: int, name: string, category: string|null, duration_minutes: int|null}|null
     */
    protected function service(Clinic $clinic, Branch $branch, int $id): ?array
    {
        return collect($this->services($clinic, $branch))->firstWhere('id', $id);
    }
}
