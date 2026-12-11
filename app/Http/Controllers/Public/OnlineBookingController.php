<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Rules\IndianMobile;
use App\Services\Appointments\AppointmentAvailabilityService;
use App\Services\Appointments\OnlineBooking;
use App\Services\ClinicContext;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The clinic's booking page, open to anyone with the link. Everything runs for
 * the one clinic the link names; the rules are in `OnlineBooking`.
 */
class OnlineBookingController extends Controller
{
    public function __construct(
        protected OnlineBooking $booking,
        protected AppointmentAvailabilityService $availability,
        protected ClinicContext $context,
    ) {}

    public function show(Request $request, string $slug): Response
    {
        $clinic = $this->booking->clinic($slug) ?? abort(404);

        return $this->context->runForClinic($clinic, null, function () use ($request, $clinic) {
            $branches = $this->booking->branches($clinic);
            $branch = $branches->firstWhere('id', $request->integer('branch')) ?? $branches->first() ?? abort(404);
            $providers = $this->availability->providers($clinic, $branch);
            $doctor = $providers->firstWhere('id', $request->integer('doctor'));
            $providerIds = $doctor ? [$doctor->id] : $providers->pluck('id')->all();

            $today = ClinicClock::today();
            $days = $this->availability->branchDays($clinic, $branch, $today, $this->booking->lastDate());
            $asked = $request->query('date');
            $date = is_string($asked) && isset($days[$asked]) ? $asked : ($this->booking->firstFreeDate($clinic, $branch, $providerIds) ?? $today->toDateString());

            return Inertia::render('Public/Book', [
                'clinic' => ['name' => $clinic->branding_name, 'logo_url' => $clinic->logo_url, 'phone' => $branch->phone ?: $clinic->contact_phone],
                'branches' => $branches->map(fn (Branch $row) => ['id' => $row->id, 'name' => $row->display_name ?: $row->name, 'address' => $this->address($row)])->values(),
                'branch_id' => $branch->id,
                'doctors' => $providers->map(fn (ClinicEmployee $row) => ['id' => $row->id, 'name' => $row->name, 'specialty' => $row->practitionerProfile?->specialty])->values(),
                'doctor_id' => $doctor?->id,
                'days' => collect($days)->map(fn (array $day, string $key) => ['date' => $key, 'open' => $day['open']])->values(),
                'date' => $date,
                'slots' => $this->booking->slots($clinic, $branch, $providerIds, CarbonImmutable::parse($date)),
                'booked' => $request->session()->get('online_booking'),
                'url' => route('public.booking', $clinic->slug),
            ]);
        });
    }

    public function store(Request $request, string $slug): RedirectResponse
    {
        $clinic = $this->booking->clinic($slug) ?? abort(404);

        // A field no person sees: only a script fills it in, and it is told nothing.
        if (filled($request->input('website_url'))) {
            return redirect()->route('public.booking', $clinic->slug);
        }

        $request->merge(['phone' => IndianMobile::normalize($request->input('phone')) ?? $request->input('phone')]);
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'doctor_id' => ['nullable', 'integer'],
            'start' => ['required', 'date_format:Y-m-d\TH:i:s'],
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'phone' => ['required', new IndianMobile],
            'reason' => ['nullable', 'string', 'max:150'],
        ], [
            'start.required' => 'Choose a time.',
            'name.required' => 'Tell us your name.',
            'phone.required' => 'We need your mobile number.',
        ]);

        return $this->context->runForClinic($clinic, null, function () use ($request, $clinic, $data) {
            $branch = $this->booking->branches($clinic)->firstWhere('id', (int) $data['branch_id']) ?? abort(404);
            $appointment = $this->booking->book($clinic, $branch, [
                'doctor_id' => isset($data['doctor_id']) ? (int) $data['doctor_id'] : null,
                // Clinic wall-clock digits, as the desk's bookings are stored (`ClinicClock`).
                'start' => CarbonImmutable::parse($data['start']),
                'name' => trim($data['name']),
                'phone' => $data['phone'],
                'reason' => $data['reason'] ?? null,
            ]);

            $request->session()->flash('online_booking', [
                'start' => $appointment->scheduled_at->format('Y-m-d\TH:i:s'),
                'doctor' => ClinicEmployee::query()->withoutGlobalScopes()->find($appointment->practitioner_id)?->name,
                'branch' => $branch->display_name ?: $branch->name,
                'address' => $this->address($branch),
            ]);

            return redirect()->route('public.booking', $clinic->slug);
        });
    }

    private function address(Branch $branch): ?string
    {
        return collect([$branch->address_line1, $branch->address_line2, $branch->city, $branch->pincode])->filter()->implode(', ') ?: null;
    }
}
