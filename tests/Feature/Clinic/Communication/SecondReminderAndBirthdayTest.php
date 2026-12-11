<?php

use App\Models\ClinicWhatsAppSettings;
use App\Models\Notification;
use App\Models\WhatsAppConnection;
use App\Models\WhatsAppTemplate;
use App\Services\Communication\PatientMessaging;
use App\Services\WhatsApp\ClinicWhatsApp;
use Carbon\CarbonImmutable;
use Tests\Support\ReceptionFixture;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 07:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('reminder-clinic');
    $connection = WhatsAppConnection::create(['mode' => WhatsAppConnection::SHARED, 'label' => 'OralCares common', 'display_phone_number' => '919000000001',
        'phone_number_id' => 'PN-SHARED', 'business_account_id' => 'WABA-1', 'access_token' => 'EAA-shared', 'status' => 'active']);
    $this->switchOn = function (string $code) use ($connection) {
        WhatsAppTemplate::create(['whatsapp_connection_id' => $connection->id, 'automation_key' => $code, 'name' => "oc_{$code}",
            'body' => ClinicWhatsApp::catalog()[$code]['body'], 'status' => 'approved']);
        ClinicWhatsAppSettings::query()->withoutGlobalScopes()->updateOrCreate(['clinic_id' => $this->f->clinic->id],
            ['enabled' => true, 'mode' => 'common', 'automations' => [$code => true]]);
    };
    $this->book = function () {
        $appointment = $this->f->appointment($this->f->patient('Rahul', 'Sharma'), $this->f->doctorA, CarbonImmutable::parse('2026-10-09 17:30'));
        app(PatientMessaging::class)->appointmentsBooked([$appointment]);

        return $appointment;
    };
    $this->keys = fn () => Notification::query()->where('clinic_id', $this->f->clinic->id)->orderBy('id')->pluck('event_key')->all();
});

test('a clinic that switched it on also reminds two hours before, and cancelling withdraws both reminders', function () {
    ($this->switchOn)('appointment_reminder_soon');

    $appointment = ($this->book)();

    $soon = Notification::query()->where('event_key', "appointment_reminder:{$appointment->id}:soon:202610091730")->sole();
    expect($soon->scheduled_at->format('Y-m-d H:i'))->toBe('2026-10-09 15:30')
        ->and($soon->channel)->toBe('whatsapp');

    app(PatientMessaging::class)->appointmentCancelled($appointment);

    expect(Notification::query()->where('event_key', 'like', "appointment_reminder:{$appointment->id}:%")->pluck('status')->all())
        ->toBe(['cancelled', 'cancelled']);
});

test('there is no second reminder unless the clinic switched it on', function () {
    $appointment = ($this->book)();

    expect(($this->keys)())->toBe(["appointment_confirmed:{$appointment->id}", "appointment_reminder:{$appointment->id}:202610091730"]);
});

test('a patient born today is wished once, at ten in the morning', function () {
    ($this->switchOn)('birthday_wish');
    $born = $this->f->patient('Meera', 'Iyer', ['date_of_birth' => '1990-10-07']);
    $this->f->patient('Vikram', 'Shetty', ['date_of_birth' => '1990-10-08']);

    $this->artisan('clinic:queue-scheduled-messages')->assertSuccessful();
    $this->artisan('clinic:queue-scheduled-messages')->assertSuccessful();

    $wish = Notification::query()->where('clinic_id', $this->f->clinic->id)->sole();
    expect($wish->event_key)->toBe("birthday:{$born->id}:2026")
        ->and($wish->scheduled_at->format('Y-m-d H:i'))->toBe('2026-10-07 10:00');
});

test('someone born on 29 February is wished on the 28th in other years', function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-28 09:00', 'Asia/Kolkata'));
    ($this->switchOn)('birthday_wish');
    $born = $this->f->patient('Leela', 'Das', ['date_of_birth' => '1996-02-29']);

    $this->artisan('clinic:queue-scheduled-messages')->assertSuccessful();

    expect(($this->keys)())->toBe(["birthday:{$born->id}:2027"]);
});

test('no wish is queued late in the evening', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 21:00', 'Asia/Kolkata'));
    ($this->switchOn)('birthday_wish');
    $this->f->patient('Meera', 'Iyer', ['date_of_birth' => '1990-10-07']);

    $this->artisan('clinic:queue-scheduled-messages')->assertSuccessful();

    expect(($this->keys)())->toBe([]);
});
