<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\AppointmentWaitlistEntry;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Patient;
use App\Services\Appointments\AppointmentAvailabilityService;
use App\Services\Appointments\AppointmentWaitlist;
use App\Services\ClinicContext;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Patient\PatientCareGuard;
use App\Support\ClinicClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Adding to and taking off the branch's waiting list. Booking from it is the calendar's own booking. */
class AppointmentWaitlistController extends Controller
{
    public function __construct(
        protected ClinicContext $clinicContext,
        protected AppointmentWaitlist $waitlist,
        protected AppointmentAvailabilityService $availability,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        [$clinic, $branch] = $this->scope();
        $providerIds = $this->availability->providers($clinic, $branch)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $data = $request->validate([
            'patient_id' => ['nullable', 'integer'],
            'name' => ['required_without:patient_id', 'nullable', 'string', 'max:150'],
            'phone' => ['required_without:patient_id', 'nullable', 'string', 'regex:/^[0-9+\-\s]{7,20}$/'],
            'practitioner_id' => ['nullable', 'integer', Rule::in($providerIds)],
            'wanted_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.ClinicClock::today()->toDateString()],
            'wanted_period' => ['nullable', Rule::in(AppointmentWaitlistEntry::PERIODS)],
            'note' => ['nullable', 'string', 'max:200'],
        ], [
            'name.required_without' => 'Enter their name.',
            'phone.required_without' => 'Enter a mobile number.',
            'phone.regex' => 'Enter a valid mobile number.',
            'practitioner_id.in' => 'Choose a provider who works at this branch.',
            'wanted_date.after_or_equal' => 'Choose today or a later date.',
        ]);

        $name = trim((string) ($data['name'] ?? ''));
        $phone = preg_replace('/\s+/', '', (string) ($data['phone'] ?? ''));

        if (! empty($data['patient_id'])) {
            $patient = Patient::withoutGlobalScopes()->where('clinic_id', $clinic->id)->find($data['patient_id'])
                ?? throw ValidationException::withMessages(['patient_id' => 'Choose a patient of this clinic.']);
            if (! app(PatientBranchAccess::class)->allows($patient)) {
                throw ValidationException::withMessages(['patient_id' => 'Choose a patient of this clinic.']);
            }
            app(PatientCareGuard::class)->assertCanReceiveCare($patient);
            $name = $patient->full_name;
            $phone = (string) ($patient->phone ?: $phone);
            if ($phone === '') {
                throw ValidationException::withMessages(['phone' => 'This patient has no mobile number on record. Enter one.']);
            }
        }

        $entry = $this->waitlist->add($clinic, $branch, [
            'patient_id' => $data['patient_id'] ?? null,
            'name' => $name,
            'phone' => $phone,
            'practitioner_id' => $data['practitioner_id'] ?? null,
            'wanted_date' => $data['wanted_date'] ?? null,
            'wanted_period' => $data['wanted_period'] ?? null,
            'note' => $data['note'] ?? null,
        ], $request->user());

        return back()->with('success', "{$entry->name} is on the waiting list.");
    }

    public function destroy(Request $request, AppointmentWaitlistEntry $entry): RedirectResponse
    {
        [$clinic, $branch] = $this->scope();
        abort_unless((int) $entry->clinic_id === $clinic->id && (int) $entry->branch_id === $branch->id && $entry->status === AppointmentWaitlistEntry::WAITING && $this->waitlist->visible($entry), 404);

        $this->waitlist->close($entry, AppointmentWaitlistEntry::REMOVED, $request->user());

        return back()->with('success', "{$entry->name} is off the waiting list.");
    }

    /**
     * @return array{0: Clinic, 1: Branch}
     */
    private function scope(): array
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403, 'No active clinic selected.');

        return [$clinic, $this->clinicContext->requireBranch()];
    }
}
