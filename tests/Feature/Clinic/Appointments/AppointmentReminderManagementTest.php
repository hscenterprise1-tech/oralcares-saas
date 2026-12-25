<?php

use App\ClinicRole;
use App\Jobs\SendClinicWhatsAppMessage;
use App\Models\ClinicWhatsAppMessage;
use App\Models\ClinicWhatsAppSettings;
use App\Models\ConsentRecord;
use App\Models\Notification;
use App\Models\SecurityAuditLog;
use App\Models\WhatsAppConnection;
use App\Models\WhatsAppTemplate;
use App\Services\Communication\PatientMessaging;
use App\Services\NotificationService;
use App\Services\WhatsApp\ClinicWhatsApp;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * The reminders screen: the existing WhatsApp queue, seen and acted on within the member's branch and reach.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 07:00', 'Asia/Kolkata'));
    Queue::fake();
    $this->f = ReceptionFixture::make('reminder-screen');
    [$desk, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $this->asDesk = fn () => $this->actingAs($desk)->withSession($session);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);

    $this->appointment = $this->f->appointment($this->f->patient('Rahul', 'Sharma'), $this->f->doctorA, CarbonImmutable::parse('2026-10-09 17:30'));
    app(PatientMessaging::class)->appointmentsBooked([$this->appointment]);
    $this->consent = fn () => ConsentRecord::create(['clinic_id' => $this->f->clinic->id, 'patient_id' => $this->appointment->patient_id, 'consent_type' => 'whatsapp', 'status' => ConsentRecord::GRANTED, 'granted_at' => now()]);
    $this->reminder = fn () => Notification::query()->where('event_key', "appointment_reminder:{$this->appointment->id}:202610091730")->sole();
});

test('a reminder is listed as pending, is on WhatsApp only, and is queued once however often it is asked for', function () {
    app(PatientMessaging::class)->appointmentsBooked([$this->appointment]);

    expect(($this->reminder)()->channel)->toBe('whatsapp');
    ($this->asDesk)()->get(route('clinic.appointments.reminders'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('rows', 1)
        ->where('rows.0.status', 'pending')
        ->where('rows.0.patient', 'Rahul Sharma')
        ->where('rows.0.due_at', '2026-10-08T17:30:00')
        ->where('config.problem', fn ($problem) => $problem !== null)
        ->missing('rows.0.phone'));
});

test('a reminder WhatsApp cannot send shows as failed with the reason and nothing is sent another way', function () {
    $message = ($this->reminder)();

    app(NotificationService::class)->sendNotification($message);

    expect($message->fresh())->status->toBe('skipped')->channel->toBe('whatsapp')
        ->and($message->fresh()->failed_reason)->not->toBeEmpty();
    ($this->asDesk)()->get(route('clinic.appointments.reminders'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.status', 'failed')->where('rows.0.can_retry', false));
});

test('the desk cancels a waiting reminder and can queue it again, each recorded', function () {
    ($this->asDesk)()->post(route('clinic.appointments.reminders.cancel', ($this->reminder)()->id))->assertSessionHasNoErrors();
    expect(($this->reminder)()->status)->toBe('cancelled');

    ($this->asDesk)()->post(route('clinic.appointments.reminders.restore', ($this->reminder)()->id))->assertSessionHasNoErrors();
    expect(($this->reminder)()->status)->toBe('pending')
        ->and(SecurityAuditLog::query()->whereIn('event', ['appointment.reminder_cancelled', 'appointment.reminder_restored'])->count())->toBe(2);
});

test('a refused reminder is retried on the same message', function () {
    $connection = WhatsAppConnection::create(['mode' => WhatsAppConnection::SHARED, 'label' => 'Common', 'display_phone_number' => '919000000001',
        'phone_number_id' => 'PN-1', 'business_account_id' => 'WABA-1', 'access_token' => 'EAA', 'status' => 'active']);
    WhatsAppTemplate::create(['whatsapp_connection_id' => $connection->id, 'automation_key' => 'appointment_reminder', 'name' => 'oc_reminder',
        'body' => ClinicWhatsApp::catalog()['appointment_reminder']['body'], 'status' => 'approved']);
    ClinicWhatsAppSettings::query()->withoutGlobalScopes()->updateOrCreate(['clinic_id' => $this->f->clinic->id],
        ['enabled' => true, 'mode' => 'common', 'require_opt_in' => true, 'automations' => ['appointment_reminder' => true]]);
    ($this->consent)();
    $message = ($this->reminder)();
    $delivery = app(ClinicWhatsApp::class)->deliver($message);
    $delivery->update(['status' => ClinicWhatsAppMessage::FAILED, 'failure_reason' => 'Meta refused it.']);
    $message->update(['status' => 'failed', 'failed_reason' => 'Meta refused it.']);

    ($this->asDesk)()->post(route('clinic.appointments.reminders.retry', $message->id))->assertSessionHasNoErrors();

    expect($delivery->fresh()->status)->toBe(ClinicWhatsAppMessage::QUEUED)
        ->and(ClinicWhatsAppMessage::query()->withoutGlobalScopes()->where('notification_id', $message->id)->count())->toBe(1);
});

test('another clinic\'s reminder and another doctor\'s patient are not found', function () {
    $other = ReceptionFixture::make('reminder-other');
    $theirs = $other->appointment($other->patient(), $other->doctorA, CarbonImmutable::parse('2026-10-09 12:00'));
    app(PatientMessaging::class)->appointmentsBooked([$theirs]);
    $foreign = Notification::query()->where('clinic_id', $other->clinic->id)->where('event_key', 'like', 'appointment_reminder:%')->sole();

    ($this->asDesk)()->post(route('clinic.appointments.reminders.cancel', $foreign->id))->assertNotFound();
    expect($foreign->fresh()->status)->toBe('pending');

    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->f->doctor('Dr. Meera Shah', $user);
    $asDoctor = fn () => $this->actingAs($user)->withSession($session);
    app()->forgetScopedInstances();

    $asDoctor()->get(route('clinic.appointments.reminders'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('rows', 0));
    $asDoctor()->post(route('clinic.appointments.reminders.cancel', ($this->reminder)()->id))->assertForbidden();
});

test('the owner sets which reminders go and how long before; the desk cannot', function () {
    ($this->asDesk)()->put(route('clinic.appointments.reminders.settings'), ['enabled' => true, 'second' => false, 'lead_hours' => 4])->assertForbidden();

    ($this->asOwner)()->put(route('clinic.appointments.reminders.settings'), ['enabled' => true, 'second' => false, 'lead_hours' => 4])->assertSessionHasNoErrors();

    $next = $this->f->appointment($this->f->patient('Meera', 'Iyer'), $this->f->doctorB, CarbonImmutable::parse('2026-10-09 12:00'));
    app(PatientMessaging::class)->appointmentsBooked([$next]);
    expect(Notification::query()->where('event_key', "appointment_reminder:{$next->id}:202610091200")->sole()->scheduled_at->format('d H:i'))->toBe('09 08:00');
});

/** WhatsApp on for reminders, with a working OralCares number and, when asked, the clinic's own. */
function reminderSender(object $test, string $mode, bool $ownConnected = false, bool $optIn = true): void
{
    foreach (array_filter([WhatsAppConnection::SHARED, $ownConnected ? WhatsAppConnection::OWNED : null]) as $kind) {
        $connection = WhatsAppConnection::create(['mode' => $kind, 'clinic_id' => $kind === WhatsAppConnection::OWNED ? $test->f->clinic->id : null, 'label' => $kind,
            'phone_number_id' => "PN-{$kind}", 'access_token' => 'EAA', 'status' => 'active']);
        WhatsAppTemplate::create(['whatsapp_connection_id' => $connection->id, 'automation_key' => 'appointment_reminder', 'name' => 'oc_reminder',
            'body' => ClinicWhatsApp::catalog()['appointment_reminder']['body'], 'status' => 'approved']);
    }
    ClinicWhatsAppSettings::query()->withoutGlobalScopes()->updateOrCreate(['clinic_id' => $test->f->clinic->id],
        ['enabled' => true, 'mode' => $mode, 'require_opt_in' => $optIn, 'automations' => ['appointment_reminder' => true]]);
}

test('the clinic\'s choice of sender carries the reminder, and the log keeps the clinic, sender, status and provider id', function (string $mode) {
    reminderSender($this, $mode, ownConnected: true);
    ($this->consent)();
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.SENT']]])]);
    $message = ($this->reminder)();

    app(NotificationService::class)->sendNotification($message);
    $delivery = ClinicWhatsAppMessage::query()->withoutGlobalScopes()->where('notification_id', $message->id)->sole();
    app()->call([new SendClinicWhatsAppMessage($delivery->id), 'handle']);

    expect($delivery->fresh())->clinic_id->toBe($this->f->clinic->id)->status->toBe('sent')->provider_message_id->toBe('wamid.SENT')
        ->and($delivery->connection->mode)->toBe($mode === 'own' ? WhatsAppConnection::OWNED : WhatsAppConnection::SHARED)
        ->and($message->fresh()->metadata['sender_mode'])->toBe($mode);
})->with(['common', 'own']);

test('an own number that is not connected is never replaced by the OralCares number', function () {
    reminderSender($this, 'own');
    ($this->consent)();
    $message = ($this->reminder)();

    app(NotificationService::class)->sendNotification($message);

    $delivery = ClinicWhatsAppMessage::query()->withoutGlobalScopes()->where('notification_id', $message->id)->sole();
    expect($delivery)->status->toBe('skipped')->whatsapp_connection_id->toBeNull()
        ->and($message->fresh())->status->toBe('skipped')->failed_reason->toContain('Your clinic’s WhatsApp number is not connected')
        ->and($message->fresh()->metadata['sender_mode'])->toBe('own');
    Queue::assertNotPushed(SendClinicWhatsAppMessage::class);
});

test('a reminder needs consent even where the clinic does not ask for it, and a valid mobile', function (string $missing) {
    reminderSender($this, 'common', optIn: false);
    if ($missing === 'mobile') {
        ($this->consent)();
        $this->appointment->patient->update(['phone' => '12345']);
    }
    $message = ($this->reminder)();

    app(NotificationService::class)->sendNotification($message);

    expect(ClinicWhatsAppMessage::query()->withoutGlobalScopes()->where('notification_id', $message->id)->sole()->failure_reason)
        ->toBe($missing === 'mobile' ? 'The patient has no valid mobile number.' : 'The patient has not agreed to WhatsApp messages.');
    Queue::assertNotPushed(SendClinicWhatsAppMessage::class);
})->with(['consent', 'mobile']);
