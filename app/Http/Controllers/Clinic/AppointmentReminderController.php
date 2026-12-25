<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\Http\Controllers\Clinic\Concerns\ScopesAppointments;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Notification;
use App\Services\Appointments\AppointmentReminders;
use App\Support\ClinicClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The branch's appointment reminders: what is waiting, sent, failed or cancelled, and what the clinic asks for.
 * Seeing them takes `appointment.view`; acting on one `appointment.manage`; configuring `settings.manage`.
 */
class AppointmentReminderController extends Controller
{
    use ScopesAppointments;

    private const STATUSES = [AppointmentReminders::PENDING, AppointmentReminders::SENT, AppointmentReminders::FAILED, AppointmentReminders::CANCELLED];

    public function __construct(protected AppointmentReminders $reminders) {}

    public function index(Request $request): Response
    {
        [$clinic, $branch] = $this->scope();
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : null;
        $today = ClinicClock::today();
        $all = $this->reminders->list($clinic, $this->visibleAppointments($clinic, $branch)->whereBetween('scheduled_at', [$today->subDays(7), $today->addDays(30)->endOfDay()]));
        $counts = collect(self::STATUSES)->mapWithKeys(fn (string $of) => [$of => $all->where('status', $of)->count()]);
        $user = $request->user();

        return Inertia::render('ClinicPortal/Appointments/Reminders', [
            'branch' => $branch->display_name ?: $branch->name,
            'filters' => ['status' => $status],
            'counts' => $counts,
            'rows' => ($status ? $all->where('status', $status) : $all)->take(200)->values(),
            'config' => $this->reminders->configuration($clinic),
            'lead_hours' => AppointmentReminders::LEAD_HOURS,
            'can' => [
                'manage' => $user->hasClinicPermission(ClinicPermission::AppointmentManage),
                'configure' => $user->hasClinicPermission(ClinicPermission::SettingsManage),
            ],
            'links' => [
                'index' => route('clinic.appointments.reminders'),
                'settings' => route('clinic.appointments.reminders.settings'),
                'calendar' => route('clinic.appointments.index'),
                'history' => route('clinic.appointments.history'),
                'whatsapp' => $user->hasClinicPermission(ClinicPermission::SettingsManage) ? route('clinic.whatsapp.index') : null,
            ],
        ]);
    }

    public function cancel(Request $request, int $reminder): RedirectResponse
    {
        [$message] = $this->reminder($reminder);

        return $this->done($this->reminders->cancel($message, $request->user()), 'Reminder cancelled.', 'This reminder has already gone or been stopped.');
    }

    public function restore(Request $request, int $reminder): RedirectResponse
    {
        [$message, $appointment] = $this->reminder($reminder);

        return $this->done($this->reminders->restore($message, $appointment, $request->user()), 'Reminder queued again.', 'This reminder no longer matches the appointment.');
    }

    public function retry(Request $request, int $reminder): RedirectResponse
    {
        [$message, $appointment] = $this->reminder($reminder);
        abort_unless($appointment->scheduled_at->gt(ClinicClock::now()), 404);

        return $this->done($this->reminders->retry($message, $request->user()), 'Sending again.', 'This reminder cannot be sent again.');
    }

    public function settings(Request $request): RedirectResponse
    {
        [$clinic] = $this->scope();
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'second' => ['required', 'boolean'],
            'lead_hours' => ['required', 'integer', Rule::in(AppointmentReminders::LEAD_HOURS)],
        ]);
        $this->reminders->configure($clinic, (bool) $data['enabled'], (bool) $data['second'], (int) $data['lead_hours'], $request->user());

        return back()->with('success', 'Reminder settings saved.');
    }

    /**
     * A reminder of an appointment this member may see; anything else does not exist.
     *
     * @return array{0: Notification, 1: Appointment}
     */
    private function reminder(int $id): array
    {
        [$clinic, $branch] = $this->scope();
        $message = Notification::query()->where('clinic_id', $clinic->id)->where('recipient_type', 'patient')->findOrFail($id);
        $appointment = $this->visibleAppointments($clinic, $branch)->find($this->reminders->appointmentOf($message)) ?? abort(404);

        return [$message, $appointment];
    }

    private function done(bool $done, string $yes, string $no): RedirectResponse
    {
        return $done ? back()->with('success', $yes) : back()->withErrors(['reminder' => $no]);
    }
}
