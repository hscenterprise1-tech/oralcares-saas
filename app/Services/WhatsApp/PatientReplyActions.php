<?php

namespace App\Services\WhatsApp;

use App\AppointmentStatus;
use App\ClinicMembershipStatus;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\ClinicMembership;
use App\Models\ClinicWhatsAppMessage;
use App\Models\Patient;
use App\Models\User;
use App\Services\Appointments\AppointmentBookingService;
use App\Services\Patient\ClinicWorkAlerts;
use App\Shared\Notification\DTO\NotificationActionDTO;
use App\Shared\Notification\DTO\SendNotificationDTO;
use App\Shared\Notification\Enums\NotificationCategory;
use App\Shared\Notification\Enums\NotificationPriority;
use App\Support\ClinicClock;

/**
 * A patient who answers an appointment message with "confirm" or "cancel"
 * has the booking updated, and the owner is told.
 *
 * Only a whole reply that is one of the words counts, only after the clinic
 * wrote to that phone about an appointment in the last week, and only when
 * exactly one booking in the next week could be meant. Anything else is left
 * for the desk to read.
 */
class PatientReplyActions
{
    private const CONFIRM = ['confirm', 'confirmed', 'yes', 'haan', 'ha', 'हाँ', 'हां', 'कन्फर्म'];

    private const CANCEL = ['cancel', 'cancel karo', 'cancel kar do', 'cancel appointment', 'रद्द', 'रद्द करें', 'कैंसल'];

    private const DAYS = 7;

    public function __construct(
        protected AppointmentBookingService $bookings,
        protected ClinicWorkAlerts $alerts,
    ) {}

    public function enabled(Clinic $clinic): bool
    {
        return (bool) ($clinic->communication_config['whatsapp_replies'] ?? true);
    }

    public function handle(int $clinicId, string $phone, string $text): void
    {
        $word = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[.!,।]+/u', ' ', mb_strtolower($text))));
        $confirm = in_array($word, self::CONFIRM, true);
        if (! $confirm && ! in_array($word, self::CANCEL, true)) {
            return;
        }

        $clinic = Clinic::query()->find($clinicId);
        if (! $clinic || ! $this->enabled($clinic)) {
            return;
        }

        $patientIds = ClinicWhatsAppMessage::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinicId)->where('direction', 'outbound')->where('recipient_phone', $phone)
            ->where('automation_key', 'like', 'appointment%')->where('created_at', '>=', now()->subDays(self::DAYS))
            ->whereNotNull('patient_id')->distinct()->pluck('patient_id');
        $now = ClinicClock::now();
        $upcoming = Appointment::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)->whereIn('patient_id', $patientIds)
            ->whereIn('status', [AppointmentStatus::Scheduled->value, AppointmentStatus::Confirmed->value])
            ->whereBetween('scheduled_at', [$now, $now->addDays(self::DAYS)])
            ->limit(2)->get();
        if ($upcoming->count() !== 1) {
            return;
        }
        $appointment = $upcoming->first();

        if ($confirm) {
            if ($appointment->status !== AppointmentStatus::Scheduled) {
                return;
            }
            $this->bookings->setStatus($clinic, $appointment, AppointmentStatus::Confirmed, null);
        } else {
            $this->bookings->cancel($clinic, $appointment, 'Patient cancelled on WhatsApp', AppointmentBookingService::SCOPE_THIS, null);
        }

        $this->tellOwner($clinic, $appointment, $confirm);
    }

    private function tellOwner(Clinic $clinic, Appointment $appointment, bool $confirmed): void
    {
        $name = Patient::query()->withoutGlobalScopes()->find($appointment->patient_id)?->full_name ?? 'A patient';
        $what = $confirmed ? 'confirmed' : 'cancelled';
        $owners = User::query()->whereIn('id', ClinicMembership::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->where('is_primary_owner', true)->where('status', ClinicMembershipStatus::Active)->select('user_id'))->get();

        foreach ($owners as $owner) {
            $this->alerts->notify($owner, $clinic, "whatsapp_reply:{$appointment->id}:{$what}", new SendNotificationDTO(
                title: "{$name} {$what} on WhatsApp",
                message: 'Appointment on '.$appointment->scheduled_at->format('D j M, g:i A').'.',
                category: NotificationCategory::INFORMATION,
                priority: $confirmed ? NotificationPriority::NORMAL : NotificationPriority::HIGH,
                clinicId: $clinic->id,
                actions: [new NotificationActionDTO('Open the calendar', route('clinic.dashboard'))],
            ));
        }
    }
}
