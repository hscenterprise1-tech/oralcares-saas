<?php

namespace App\Services\Appointments;

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\ClinicWhatsAppMessage;
use App\Models\Notification;
use App\Models\User;
use App\Services\Communication\PatientMessaging;
use App\Services\Security\SecurityAudit;
use App\Services\WhatsApp\ClinicWhatsApp;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Appointment reminders as they stand, over the existing patient message queue: `PatientMessaging` writes them,
 * the dispatcher hands them to `ClinicWhatsApp` on the clinic's own settings and templates. Nothing is queued or
 * sent from here except by the actions below.
 */
class AppointmentReminders
{
    public const PENDING = 'pending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    /** The first reminder and the later one. */
    public const CODES = ['appointment_reminder', 'appointment_reminder_soon'];

    public const LEAD_HOURS = [2, 4, 6, 12, 24, 48];

    public function __construct(
        protected ClinicWhatsApp $whatsApp,
        protected PatientMessaging $messaging,
        protected SecurityAudit $audit,
    ) {}

    /**
     * The reminders of the appointments the query allows (already held to clinic, branch and reach).
     *
     * @param  Builder<Appointment>  $appointments
     * @return Collection<int, array<string, mixed>>
     */
    public function list(Clinic $clinic, Builder $appointments): Collection
    {
        $booked = $appointments->whereNotNull('patient_id')->with(['patient:id,first_name,last_name,name', 'practitioner:id,name'])
            ->orderBy('scheduled_at')->limit(500)->get()->keyBy('id');
        if ($booked->isEmpty()) {
            return collect();
        }

        $messages = Notification::query()->where('clinic_id', $clinic->id)->where('recipient_type', 'patient')
            ->whereIn('recipient_id', $booked->pluck('patient_id')->unique())->where('event_key', 'like', 'appointment_reminder:%')
            ->with(['template' => fn ($query) => $query->withoutGlobalScopes()])->orderByDesc('id')->limit(2000)->get()
            ->filter(fn (Notification $message) => $booked->has($this->appointmentOf($message)));
        $deliveries = ClinicWhatsAppMessage::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->whereIn('notification_id', $messages->pluck('id'))->get()->keyBy('notification_id');

        $sender = $this->whatsApp->settings($clinic)->mode;

        $carried = [];

        return $messages->map(function (Notification $message) use ($booked, $deliveries, $sender, $clinic, &$carried) {
            $appointment = $booked->get($this->appointmentOf($message));
            $delivery = $deliveries->get($message->id);
            $status = $this->statusOf($message);
            $code = (string) $message->template?->code;

            return [
                'id' => $message->id,
                'appointment_id' => $appointment->id,
                'reference' => AppointmentPresenter::reference($appointment->id),
                'patient' => $appointment->patient?->full_name ?? 'Patient',
                'doctor' => $appointment->practitioner?->name,
                'appointment_at' => $appointment->scheduled_at->format('Y-m-d\TH:i:s'),
                'kind' => $message->template?->code === 'appointment_reminder_soon' ? 'Same-day reminder' : 'Reminder',
                'status' => $status,
                'due_at' => $message->scheduled_at?->format('Y-m-d\TH:i:s'),
                'sent_at' => $message->sent_at && ! $message->wasNeverSent() ? ClinicClock::fromUtc($message->sent_at)->format('Y-m-d\TH:i:s') : null,
                'reason' => match (true) {
                    $message->wasNeverSent() => PatientMessaging::NEVER_SENT,
                    $status === self::FAILED => $message->failed_reason ?? $delivery?->failure_reason,
                    $status === self::PENDING && ! ($carried[$code] ??= $this->whatsApp->carries($clinic, $code)) => PatientMessaging::CANNOT_SEND_NOW,
                    default => null,
                },
                'sender' => ($message->metadata['sender_mode'] ?? ($message->status === self::PENDING ? $sender : null)),
                'attempts' => $delivery?->attempts ?? 0,
                'can_cancel' => $message->status === self::PENDING,
                'can_retry' => $status === self::FAILED && $delivery?->status === ClinicWhatsAppMessage::FAILED && $appointment->scheduled_at->gt(ClinicClock::now()),
                'can_restore' => $status === self::CANCELLED && $this->restorable($message, $appointment),
            ];
        })->sortBy('appointment_at')->values();
    }

    public function statusOf(Notification $message): string
    {
        if ($message->wasNeverSent()) {
            return self::FAILED;
        }

        return match ($message->status) {
            'sent', 'delivered', 'read' => self::SENT,
            'failed', 'skipped' => self::FAILED,
            'cancelled' => self::CANCELLED,
            default => self::PENDING,
        };
    }

    /** The appointment a reminder's event key names, or 0. */
    public function appointmentOf(Notification $message): int
    {
        return preg_match('/^appointment_reminder:(\d+):/', (string) $message->getAttribute('event_key'), $match) ? (int) $match[1] : 0;
    }

    /** Do not send this one. Only while it has not been picked up to send. */
    public function cancel(Notification $message, User $by): bool
    {
        $done = Notification::query()->whereKey($message->id)->where('status', self::PENDING)->update(['status' => self::CANCELLED]) === 1;

        return $done && $this->audited('appointment.reminder_cancelled', $message, $by);
    }

    /** Queue a withdrawn reminder again, for the time it still stands for. */
    public function restore(Notification $message, Appointment $appointment, User $by): bool
    {
        if (! $this->restorable($message, $appointment)) {
            return false;
        }
        $done = Notification::query()->whereKey($message->id)->where('status', self::CANCELLED)->update(['status' => self::PENDING, 'failed_reason' => null]) === 1;

        return $done && $this->audited('appointment.reminder_restored', $message, $by);
    }

    /** Send again one WhatsApp refused, on the same row, so it can never become two. */
    public function retry(Notification $message, User $by): bool
    {
        $delivery = ClinicWhatsAppMessage::query()->withoutGlobalScopes()->where('clinic_id', $message->clinic_id)
            ->where('notification_id', $message->id)->where('status', ClinicWhatsAppMessage::FAILED)->first();

        return $delivery !== null && $this->whatsApp->retry($delivery, $by) && $this->audited('appointment.reminder_retried', $message, $by);
    }

    /**
     * @return array{enabled: bool, second: bool, lead_hours: int, problem: ?string, whatsapp: array<string, mixed>}
     */
    public function configuration(Clinic $clinic): array
    {
        $settings = $this->whatsApp->settings($clinic);
        $status = $this->whatsApp->status($clinic, $settings);

        return [
            'enabled' => $settings->automationEnabled('appointment_reminder'),
            'second' => $settings->automationEnabled('appointment_reminder_soon'),
            'lead_hours' => $this->messaging->reminderHours($clinic),
            'problem' => match (true) {
                $status['state'] === 'not_in_plan' => 'WhatsApp is not part of your plan, so reminders are not sent.',
                $status['state'] !== 'connected' => $this->whatsApp->unavailableReason($settings),
                ! $settings->enabled => 'WhatsApp messages are switched off, so reminders are not sent.',
                ! $settings->automationEnabled('appointment_reminder') => 'The appointment reminder is switched off.',
                default => null,
            },
            'whatsapp' => ['label' => $status['label'], 'number' => $status['number'], 'mode' => $status['mode']],
        ];
    }

    /** Which reminders go and how long before. Applies to reminders queued from now on. */
    public function configure(Clinic $clinic, bool $first, bool $second, int $leadHours, User $by): void
    {
        $settings = $this->whatsApp->settings($clinic);
        $before = ['automations' => $settings->automations, 'reminder_lead_hours' => $settings->reminder_lead_hours];
        $automations = (array) $settings->automations;
        unset($automations['appointment_reminder'], $automations['appointment_reminder_soon']);
        $available = array_keys($this->whatsApp->availableAutomations($clinic));
        foreach (array_filter(['appointment_reminder' => $first, 'appointment_reminder_soon' => $second]) as $code => $on) {
            if (in_array($code, $available, true)) {
                $automations[$code] = true;
            }
        }
        $settings->fill(['automations' => $automations, 'reminder_lead_hours' => $leadHours, 'updated_by' => $by->id])->save();
        $clinic->update(['communication_config' => [...(array) $clinic->communication_config, 'reminder_hours_before' => $leadHours]]);
        $this->audit->record('whatsapp.settings_changed', $settings, ['before' => $before, 'after' => ['automations' => $automations, 'reminder_lead_hours' => $leadHours]], ['clinic_id' => $clinic->id]);
    }

    private function restorable(Notification $message, Appointment $appointment): bool
    {
        // Still the time it was written for, still to come, and the booking still stands.
        return $message->status === self::CANCELLED
            && str_ends_with((string) $message->getAttribute('event_key'), $appointment->scheduled_at->format('YmdHi'))
            && $appointment->status->isUpcoming()
            && $appointment->scheduled_at->gt(ClinicClock::now());
    }

    private function audited(string $event, Notification $message, User $by): bool
    {
        $this->audit->record($event, $message, ['notification_id' => $message->id, 'patient_id' => (int) $message->recipient_id, 'appointment_id' => $this->appointmentOf($message)],
            ['clinic_id' => $message->clinic_id, 'branch_id' => $message->branch_id, 'actor_user_id' => $by->id]);

        return true;
    }
}
