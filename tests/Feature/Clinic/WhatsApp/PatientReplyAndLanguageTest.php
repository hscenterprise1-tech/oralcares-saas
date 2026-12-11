<?php

use App\AppointmentStatus;
use App\Models\Appointment;
use App\Models\ClinicWhatsAppMessage;
use App\Models\NotificationTemplate;
use App\Models\WhatsAppConnection;
use App\Support\ClinicClock;
use Tests\Support\ReceptionFixture;

/**
 * A patient answering "confirm" or "cancel", and the language patients are
 * written to in.
 */
beforeEach(function () {
    config(['services.meta_whatsapp.app_secret' => 'app-secret']);
    $this->f = ReceptionFixture::make('reply');
    $this->connection = WhatsAppConnection::create(['mode' => WhatsAppConnection::SHARED, 'label' => 'Common', 'phone_number_id' => 'PN-SHARED', 'status' => 'active']);
    $this->patient = $this->f->patient();
    ClinicWhatsAppMessage::query()->withoutGlobalScopes()->create([
        'clinic_id' => $this->f->clinic->id, 'whatsapp_connection_id' => $this->connection->id, 'direction' => 'outbound', 'automation_key' => 'appointment_reminder',
        'patient_id' => $this->patient->id, 'recipient_phone' => '919811100001', 'status' => 'sent', 'provider_message_id' => 'wamid.OUT', 'idempotency_key' => 'test:out',
    ]);
    $this->book = fn (int $days) => Appointment::query()->withoutGlobalScopes()->create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $this->patient->id,
        'scheduled_at' => ClinicClock::now()->addDays($days), 'duration_minutes' => 30, 'status' => AppointmentStatus::Scheduled,
    ]);
    $this->says = function (string $text) {
        static $n = 0;
        $n++;
        $body = json_encode(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => 'PN-SHARED'], 'messages' => [['from' => '919811100001', 'id' => "wamid.IN{$n}", 'type' => 'text', 'text' => ['body' => $text], 'timestamp' => time()]]]]]]]]);
        $this->call('POST', '/webhooks/clinic-whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'app-secret'),
        ], $body)->assertOk();
    };
});

test('CONFIRM confirms the booking and CANCEL cancels it; other words change nothing', function () {
    $appointment = ($this->book)(1);

    ($this->says)('Can I cancel and come later?');
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Scheduled);

    ($this->says)('Confirm.');
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Confirmed);

    ($this->says)('CANCEL');
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled);
});

test('with two bookings in the week nobody guesses which one is meant', function () {
    $first = ($this->book)(1);
    $second = ($this->book)(3);

    ($this->says)('cancel');

    expect($first->fresh()->status)->toBe(AppointmentStatus::Scheduled)
        ->and($second->fresh()->status)->toBe(AppointmentStatus::Scheduled);
});

test('choosing Hindi rewrites the standard messages and leaves the clinic\'s own wording', function () {
    $standard = NotificationTemplate::create(['clinic_id' => $this->f->clinic->id, 'code' => 'appointment_reminder', 'name' => 'Reminder', 'subject' => 's', 'content' => config('clinic_messages.templates.appointment_reminder.content')]);
    $own = NotificationTemplate::create(['clinic_id' => $this->f->clinic->id, 'code' => 'birthday_wish', 'name' => 'Birthday', 'subject' => 's', 'content' => 'Our own words']);

    $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session))
        ->put('/clinic/admin/settings/automation', ['auto_no_show' => false, 'no_show_after_minutes' => 30, 'recall_months' => 6, 'message_language' => 'hi'])
        ->assertSessionHasNoErrors();

    expect($standard->fresh()->content)->toBe(config('clinic_messages_hindi.appointment_reminder.content'))
        ->and($own->fresh()->content)->toBe('Our own words');
});
