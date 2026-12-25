<?php

namespace App\Services\Dental;

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedureMaterial;
use App\Models\ClinicQueueItem;
use App\Models\Notification;
use App\Models\Prescription;
use App\QueueItemStatus;
use App\Services\Communication\PatientMessageEligibility;
use App\Services\Communication\PatientMessaging;
use App\Services\NotificationService;
use App\Services\Patient\PatientAutomation;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the visit screen tells the dentist happens by itself: before signing,
 * the rules that will apply to this patient; after signing, the messages that
 * were actually queued. It only reads. The automation itself stays where it is
 * (`PatientMessaging`, `PatientAutomation`, the booking and stock services).
 */
class VisitAutomation
{
    /** The patient messages a finished dental visit can set off. */
    private const MESSAGES = ['prescription_ready', 'appointment_confirmed', 'feedback_request', 'dental_procedure_followup', 'procedure_aftercare'];

    public function __construct(
        protected PatientMessageEligibility $eligibility,
        protected PatientMessaging $messaging,
        protected PatientAutomation $care,
    ) {}

    /**
     * @return array{
     *     blocked: ?string,
     *     channels: array<string, string>,
     *     aftercare: list<string>,
     *     recall_months: int,
     *     uses_stock: bool,
     *     has_token: bool,
     *     sent: list<array{label: string, channel: string, status: string, reason: ?string, at: ?string}>
     * }
     */
    public function for(ClinicalEncounter $encounter): array
    {
        $clinic = Clinic::query()->findOrFail($encounter->clinic_id);

        return [
            'blocked' => $this->eligibility->blockReasonFor($clinic->id, $encounter->patient_id),
            // Whether WhatsApp can carry each message now; a message it cannot carry is not sent any other way.
            'channels' => collect(self::MESSAGES)->mapWithKeys(fn (string $code) => [$code => $this->messaging->carriedByWhatsApp($clinic, $code) ? PatientMessaging::CHANNEL : 'off'])->all(),
            // The procedures that have care instructions, as patterns the screen matches its own lines against.
            'aftercare' => collect((array) config('clinic_messages.aftercare', []))
                ->map(fn (array $advice) => substr($advice['pattern'], 1, (int) strrpos($advice['pattern'], '/') - 1))->values()->all(),
            'recall_months' => $this->care->recallMonths($clinic),
            'uses_stock' => ClinicalProcedureMaterial::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->exists(),
            'has_token' => ClinicQueueItem::query()->withoutGlobalScopes()->where('encounter_id', $encounter->id)->where('status', QueueItemStatus::InConsultation)->exists(),
            'sent' => $encounter->isFinalized() ? $this->sent($clinic, $encounter) : [],
        ];
    }

    /**
     * The messages this visit queued: its own, its prescription's, and the
     * confirmations of the visits booked when it was signed.
     *
     * @return list<array{label: string, channel: string, status: string, reason: ?string, at: ?string}>
     */
    private function sent(Clinic $clinic, ClinicalEncounter $encounter): array
    {
        $prescriptions = Prescription::query()->withoutGlobalScopes()->where('encounter_id', $encounter->id)->pluck('id');
        $booked = Appointment::query()->withoutGlobalScopes()->where('clinic_id', $encounter->clinic_id)->where('patient_id', $encounter->patient_id)
            ->where('created_at', '>=', $encounter->finalized_at)->where('created_at', '<=', $encounter->finalized_at->copy()->addMinutes(5))->pluck('id');
        $keys = [
            "feedback:{$encounter->id}",
            "dental_after_visit:{$encounter->id}",
            ...$prescriptions->map(fn (int $id) => "prescription:{$id}")->all(),
            ...$booked->map(fn (int $id) => "appointment_confirmed:{$id}")->all(),
        ];

        return Notification::query()->where('clinic_id', $encounter->clinic_id)
            ->where(fn (Builder $query) => $query->whereIn('event_key', $keys)->orWhere('event_key', 'like', "aftercare:{$encounter->id}:%"))
            ->orderBy('scheduled_at')->orderBy('id')->limit(12)->with(['template' => fn ($query) => $query->withoutGlobalScopes()])
            ->get(['event_key', 'channel', 'status', 'scheduled_at', 'failed_reason', 'notification_template_id'])
            ->map(fn (Notification $message) => [
                'label' => match (strstr((string) $message->event_key, ':', true)) {
                    'feedback' => 'Feedback request',
                    'dental_after_visit' => 'After-visit check',
                    'prescription' => 'Prescription message',
                    'appointment_confirmed' => 'Next visit confirmation',
                    default => 'Care instructions',
                },
                // A waiting message can only go on WhatsApp, and says so only if WhatsApp can carry it now; one that was not
                // sent is shown as that, with why.
                'channel' => match (true) {
                    in_array($message->status, ['pending', 'processing'], true) => $this->messaging->carriedByWhatsApp($clinic, (string) $message->template?->code) ? PatientMessaging::CHANNEL : 'off',
                    $message->wasNeverSent() => 'off',
                    in_array($message->status, ['sent', 'delivered', 'read'], true) => (string) $message->channel,
                    default => 'off',
                },
                'status' => $message->wasNeverSent() ? NotificationService::SKIPPED : (string) $message->status,
                'reason' => match (true) {
                    $message->wasNeverSent() => PatientMessaging::NEVER_SENT,
                    in_array($message->status, ['skipped', 'failed'], true) => $message->failed_reason,
                    default => null,
                },
                // The clinic's wall-clock time it goes out; empty means straight away.
                'at' => $message->scheduled_at?->format('Y-m-d\TH:i:s'),
            ])->values()->all();
    }
}
