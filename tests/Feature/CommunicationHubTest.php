<?php

use App\Events\NotificationFailed;
use App\Events\NotificationQueued;
use App\Events\NotificationSent;
use App\Events\ReminderTriggered;
use App\Models\Clinic;
use App\Models\Patient;
use App\Services\ChannelResolverService;
use App\Services\CommunicationPreferenceService;
use App\Services\NotificationService;
use App\Services\ReminderService;
use App\Services\TemplateService;
use Database\Seeders\SystemRoleTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SystemRoleTemplateSeeder::class);
});

test('notification templates can render dynamic placeholders', function () {
    $clinic = Clinic::factory()->create();
    $templateService = app(TemplateService::class);

    $template = $templateService->createTemplate(
        $clinic,
        'Welcome Alert',
        'welcome',
        'Hello {{patient_name}}',
        'Welcome to {{clinic_name}}.'
    );

    $rendered = $templateService->renderTemplate($template, [
        'patient_name' => 'John Doe',
        'clinic_name' => 'OralCares Downtown',
    ]);

    expect($rendered['subject'])->toBe('Hello John Doe')
        ->and($rendered['content'])->toBe('Welcome to OralCares Downtown.');
});

test('communication preferences and quiet hours mapping checks', function () {
    $clinic = Clinic::factory()->create();
    $prefService = app(CommunicationPreferenceService::class);

    // 1. Set SMS disabled
    $prefService->setPreference($clinic, 'sms', false);
    expect($prefService->isChannelEnabled($clinic, 'sms'))->toBeFalse();

    // 2. Set quiet hours on WhatsApp (22:00 to 08:00)
    $prefService->setPreference($clinic, 'whatsapp', true, '22:00:00', '08:00:00');

    // WhatsApp disabled inside quiet hours (e.g. 23:30:00)
    expect($prefService->isChannelEnabled($clinic, 'whatsapp', '23:30:00'))->toBeFalse()
        // WhatsApp enabled outside quiet hours (e.g. 10:00:00)
        ->and($prefService->isChannelEnabled($clinic, 'whatsapp', '10:00:00'))->toBeTrue();
});

test('a patient resolves to WhatsApp only, and nobody resolves to SMS', function () {
    $clinic = Clinic::factory()->create();
    $prefService = app(CommunicationPreferenceService::class);
    $resolver = app(ChannelResolverService::class);

    expect($resolver->resolvePreferredChannel($clinic, 'Patient', 1))->toBe('whatsapp')
        ->and($resolver->resolvePreferredChannel($clinic, 'user', 1))->toBe('whatsapp');

    // Turning WhatsApp off gives a patient no other channel; others move to e-mail, never SMS.
    $prefService->setPreference($clinic, 'whatsapp', false);
    expect($resolver->resolvePreferredChannel($clinic, 'Patient', 1))->toBe('whatsapp')
        ->and($resolver->resolvePreferredChannel($clinic, 'user', 1))->toBe('email');

    $prefService->setPreference($clinic, 'email', false);
    expect($resolver->resolvePreferredChannel($clinic, 'user', 1))->toBe('in_app');
});

test('notification queuing, mock send execution, and event dispatching', function () {
    Event::fake([
        NotificationQueued::class,
        NotificationSent::class,
        NotificationFailed::class,
    ]);

    $clinic = Clinic::factory()->create();
    $patient = Patient::create(['clinic_id' => $clinic->id, 'patient_number' => 'PT-1', 'name' => 'John Doe']);

    $templateService = app(TemplateService::class);
    $notificationService = app(NotificationService::class);

    $template = $templateService->createTemplate(
        $clinic,
        'Welcome Alert',
        'welcome',
        'Hello {{patient_name}}',
        'Welcome to OralCares.'
    );

    // A patient message is queued for WhatsApp only, and SMS is refused for anyone.
    foreach ([['Patient', 'email'], ['Patient', 'sms'], ['user', 'sms']] as [$who, $channel]) {
        expect(fn () => $notificationService->queueNotification($clinic, null, $who, $patient->id, $channel, 'high', $template, []))->toThrow(InvalidArgumentException::class);
    }

    // 1. Queue
    $notification = $notificationService->queueNotification(
        $clinic,
        null,
        'user',
        $patient->id,
        'email',
        'high',
        $template,
        ['patient_name' => 'John Doe']
    );

    expect($notification->status)->toBe('pending');
    Event::assertDispatched(NotificationQueued::class);

    // 2. Send: no e-mail provider is connected, so nothing goes out and it
    // is never reported as delivered.
    $notificationService->sendNotification($notification);
    expect($notification->fresh()->status)->toBe(NotificationService::SKIPPED)
        ->and($notification->fresh()->failed_reason)->toBe(NotificationService::NO_PROVIDER_REASON)
        ->and($notification->fresh()->sent_at)->toBeNull();
    Event::assertNotDispatched(NotificationSent::class);
});

test('reminders scheduling triggers events', function () {
    Event::fake([
        ReminderTriggered::class,
    ]);

    $clinic = Clinic::factory()->create();
    $patient = Patient::create(['clinic_id' => $clinic->id, 'patient_number' => 'PT-1', 'name' => 'John Doe']);

    $templateService = app(TemplateService::class);
    $reminderService = app(ReminderService::class);

    $template = $templateService->createTemplate(
        $clinic,
        'Outstanding Payment Due',
        'due_bill',
        'Pending Invoice',
        'Total amount {{bill_amount}}'
    );

    $reminder = $reminderService->scheduleReminder(
        $clinic,
        null,
        'payment_due',
        '2026-07-20',
        'Patient',
        $patient->id,
        $template,
        ['bill_amount' => '120.00']
    );

    expect($reminder->scheduled_at->toDateString())->toBe('2026-07-20')
        ->and($reminder->status)->toBe('pending');

    Event::assertDispatched(ReminderTriggered::class);
});
