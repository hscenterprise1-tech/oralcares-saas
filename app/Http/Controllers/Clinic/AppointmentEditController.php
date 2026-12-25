<?php

namespace App\Http\Controllers\Clinic;

use App\BranchStatus;
use App\Http\Controllers\Clinic\Concerns\ScopesAppointments;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\ClinicRoom;
use App\Models\Patient;
use App\Services\Appointments\AppointmentAvailabilityService;
use App\Services\Appointments\AppointmentBookingService;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Reception\PatientFlowConfigService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Editing a booking. The member holds `appointment.manage` (the route), the booking is theirs to see, and the branch
 * it goes to is one of theirs. The rules themselves are `AppointmentBookingService::update`.
 */
class AppointmentEditController extends Controller
{
    use ScopesAppointments;

    public function __construct(
        protected AppointmentBookingService $booking,
        protected AppointmentAvailabilityService $availability,
        protected PatientFlowConfigService $flowConfig,
    ) {}

    /** What the form offers for one branch: the branches this member holds, and that branch's doctors, services and chairs. */
    public function options(Request $request, Appointment $appointment): JsonResponse
    {
        [$clinic, $branch] = $this->scope();
        $this->assertOwn($appointment, $clinic, $branch);
        $branches = $this->branches($clinic);
        $target = $branches->firstWhere('id', $request->integer('branch_id') ?: $branch->id) ?? abort(404);

        return response()->json([
            'branches' => $branches->map(fn (Branch $row) => ['id' => $row->id, 'name' => $row->display_name ?: $row->name])->values(),
            'providers' => $this->availability->providers($clinic, $target)->map(fn (ClinicEmployee $row) => ['id' => $row->id, 'name' => $row->name])->values(),
            'services' => $this->services($clinic, $target),
            'rooms' => $this->flowConfig->roomsEnabled($clinic)
                ? ClinicRoom::query()->where('branch_id', $target->id)->where('is_active', true)->orderBy('name')->limit(100)->get(['id', 'name'])
                : [],
            'current' => [
                'room_id' => $appointment->room_id,
                'notes' => $appointment->notes,
                'service_id' => $appointment->service_id,
            ],
        ]);
    }

    public function update(Request $request, Appointment $appointment): RedirectResponse
    {
        [$clinic, $branch] = $this->scope();
        $this->assertOwn($appointment, $clinic, $branch);
        $target = $this->branches($clinic)->firstWhere('id', $request->integer('branch_id') ?: $branch->id)
            ?? throw ValidationException::withMessages(['branch_id' => 'Choose one of your branches.']);
        $providers = $this->availability->providers($clinic, $target);
        $prospect = $appointment->patient_id === null;

        $data = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'practitioner_id' => ['required', 'integer', Rule::in($providers->pluck('id')->all())],
            'room_id' => ['nullable', 'integer', Rule::exists('clinic_rooms', 'id')->where('branch_id', $target->id)->where('is_active', true)],
            'service_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'reason' => ['nullable', 'string', 'max:500'],
            'name' => [Rule::requiredIf($prospect), 'nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+\-\s]{7,20}$/'],
        ], [
            'practitioner_id.in' => 'Choose a provider who works at that branch.',
            'room_id.exists' => 'Choose a chair or room of that branch.',
            'name.required' => 'Enter their name.',
            'phone.regex' => 'Enter a valid mobile number.',
        ]);

        $provider = $providers->firstWhere('id', (int) $data['practitioner_id']);
        $serviceId = isset($data['service_id']) ? (int) $data['service_id'] : null;
        // A service already on the booking stays even if it has since been switched off.
        if ($serviceId !== null && ($serviceId !== (int) $appointment->service_id || $target->id !== $branch->id || $provider->id !== (int) $appointment->practitioner_id)) {
            $service = $this->service($clinic, $target, $serviceId) ?? throw ValidationException::withMessages(['service_id' => 'Choose a service offered at that branch.']);
            if (! $this->availability->providers($clinic, $target, $service['id'])->contains('id', $provider->id)) {
                throw ValidationException::withMessages(['practitioner_id' => "{$provider->name} does not provide {$service['name']}."]);
            }
        }
        if ($appointment->patient_id) {
            $patient = Patient::withoutGlobalScopes()->where('clinic_id', $clinic->id)->find($appointment->patient_id);
            if ($patient === null || ! app(PatientBranchAccess::class)->allows($patient)) {
                throw ValidationException::withMessages(['branch_id' => 'You do not have access to this patient.']);
            }
        }

        $changed = $this->booking->update($clinic, $appointment, [
            'scheduled_at' => CarbonImmutable::parse($data['scheduled_at'])->setSecond(0),
            'duration_minutes' => (int) $data['duration_minutes'],
            'practitioner' => $provider,
            'branch' => $target,
            'room_id' => isset($data['room_id']) ? (int) $data['room_id'] : null,
            'service_id' => $serviceId,
            'notes' => $data['notes'] ?? null,
            'prospect' => $prospect ? ['name' => trim((string) $data['name']), 'phone' => preg_replace('/\s+/', '', (string) ($data['phone'] ?? '')) ?: null] : null,
            'reason' => $data['reason'] ?? null,
        ], $request->user());

        return back()->with('success', $changed ? 'Appointment updated.' : 'Nothing was changed.');
    }

    /**
     * The clinic's open branches this member works at.
     *
     * @return Collection<int, Branch>
     */
    private function branches(Clinic $clinic): Collection
    {
        $mine = app(PatientBranchAccess::class)->branchIds();

        return Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('status', BranchStatus::Active)
            ->when($mine !== null, fn ($query) => $query->whereIn('id', $mine))
            ->orderByDesc('is_main')->orderBy('name')->limit(50)->get();
    }
}
