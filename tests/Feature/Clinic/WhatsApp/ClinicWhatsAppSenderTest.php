<?php

use App\Models\ClinicWhatsAppMessage;
use App\Models\ClinicWhatsAppSettings;
use App\Models\Notification;
use App\Models\WhatsAppConnection;
use App\Services\Communication\PatientMessaging;
use App\Services\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * The clinic's chosen sender for booking messages, and that one clinic's message log is never another's.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 07:00', 'Asia/Kolkata'));
    Queue::fake();
    $this->f = ReceptionFixture::make('sender-a');
    WhatsAppConnection::create(['mode' => WhatsAppConnection::SHARED, 'label' => 'Common', 'phone_number_id' => 'PN-S', 'status' => 'active']);
});

test('confirmation, reschedule and cancellation from an unconnected own number are skipped with the sender reason', function (string $event, string $code) {
    ClinicWhatsAppSettings::query()->withoutGlobalScopes()->updateOrCreate(['clinic_id' => $this->f->clinic->id],
        ['enabled' => true, 'mode' => 'own', 'require_opt_in' => false, 'automations' => [$code => true]]);
    $appointment = $this->f->appointment($this->f->patient(), $this->f->doctorA, CarbonImmutable::parse('2026-10-09 17:30'));
    $messaging = app(PatientMessaging::class);
    match ($event) {
        'booked' => $messaging->appointmentsBooked([$appointment]),
        'moved' => $messaging->appointmentRescheduled($appointment),
        'cancelled' => $messaging->appointmentCancelled($appointment),
    };
    $message = Notification::query()->where('event_key', 'like', "{$code}:%")->sole();

    app(NotificationService::class)->sendNotification($message);

    expect($message->fresh())->status->toBe('skipped')->channel->toBe('whatsapp')
        ->failed_reason->toContain('Your clinic’s WhatsApp number is not connected')
        ->and($message->fresh()->metadata['sender_mode'])->toBe('own')
        ->and(ClinicWhatsAppMessage::query()->withoutGlobalScopes()->sole()->whatsapp_connection_id)->toBeNull();
})->with([
    ['booked', 'appointment_confirmed'],
    ['moved', 'appointment_rescheduled'],
    ['cancelled', 'appointment_cancelled'],
]);

test('the owner\'s message log holds only their clinic\'s messages, on the common number too', function () {
    $other = ReceptionFixture::make('sender-b');
    foreach ([[$this->f, 'ours'], [$other, 'theirs']] as [$clinic, $text]) {
        ClinicWhatsAppMessage::query()->withoutGlobalScopes()->create(['clinic_id' => $clinic->clinic->id, 'whatsapp_connection_id' => WhatsAppConnection::query()->value('id'),
            'direction' => 'outbound', 'preview' => $text, 'status' => 'sent', 'idempotency_key' => "log:{$text}"]);
    }

    $this->actingAs($this->f->owner)->withSession($this->f->session)->get('/clinic/whatsapp')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('messages.data', fn ($rows) => collect($rows)->pluck('preview')->all() === ['ours'])
        ->where('summary.sent', 1));
});
