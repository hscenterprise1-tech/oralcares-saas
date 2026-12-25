<?php

use App\ClinicRole;
use App\Jobs\DispatchDuePatientMessages;
use App\Models\ClinicWhatsAppMessage;
use App\Models\ClinicWhatsAppSettings;
use App\Models\Notification;
use App\Models\WhatsAppConnection;
use App\PaymentMethod;
use App\Services\BillingService;
use App\Services\Clinical\EncounterWorkspace;
use App\Services\Communication\PatientMessaging;
use App\Services\Dental\VisitAutomation;
use App\Services\NotificationService;
use App\Services\Patient\Patient360\Patient360Sections;
use App\Services\PaymentService;
use App\Services\Physio\PhysioRecord;
use App\Services\Physio\SessionPackages;
use App\Services\QueueStateMachine;
use App\Services\Reception\ReceptionCheckIn;
use App\Services\Reception\VisitContext;
use App\Services\TemplateService;
use App\Services\Treatment\PatientTreatments;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\TreatmentFixture;

/*
 * Patients are messaged on WhatsApp or not at all. Whatever causes a message (the queue, a booking, a visit, a bill, a
 * payment, a session) it is queued for WhatsApp, never for SMS or anything else, and when WhatsApp cannot carry it the
 * message is skipped or failed with its reason.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 10:00', 'Asia/Kolkata'));
    Http::fake();
    $this->t = TreatmentFixture::make('whatsapp-only');
    $this->f = $this->t->f;
    [$this->therapistUser, $this->therapistSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->therapist = $this->f->doctor('Ms. Rehab', $this->therapistUser);
    $this->therapist->practitionerProfile()->withoutGlobalScopes()->update(['specialty' => 'Physiotherapist']);
    $this->t->actAs($this->therapistUser, $this->therapistSession);
    $this->patient = $this->f->patient('Rahul', 'Shah', ['current_practitioner_id' => $this->therapist->id]);
    $this->messages = fn () => Notification::query()->where('clinic_id', $this->f->clinic->id)->with('template:id,code')->orderBy('id')->get();
    $this->dispatchAll = function () {
        $this->travel(40)->days();
        (new DispatchDuePatientMessages)->handle(app(NotificationService::class));
        (new DispatchDuePatientMessages)->handle(app(NotificationService::class));
    };
    /** Something from every corner of the clinic that tells a patient something. */
    $this->everything = function () {
        $item = app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $this->patient, doctor: $this->therapist,
            context: VisitContext::fromInput($this->f->clinic, ['visit_specialty' => 'physiotherapy']));
        app(QueueStateMachine::class)->call($item);

        $booking = $this->f->appointment($this->patient, $this->therapist, CarbonImmutable::parse('2026-10-12 17:30'));
        $messaging = app(PatientMessaging::class);
        $messaging->appointmentsBooked([$booking]);
        $messaging->appointmentRescheduled($booking);
        $messaging->appointmentMissed($booking);
        $messaging->appointmentCancelled($booking);

        $bill = app(BillingService::class)->createBill($this->f->clinic, $this->patient, $this->f->branch, [['description' => 'Session', 'quantity' => 1, 'unit_price' => 500]]);
        app(PaymentService::class)->recordPayment($bill, PaymentMethod::Cash, 200);

        $treatment = app(PatientTreatments::class)->startAdHoc($this->patient, 'physiotherapy', 'Knee Rehabilitation', $this->therapist, $this->f->branch, $this->therapistUser);
        $package = app(SessionPackages::class)->sell($treatment, $this->f->branch, ['name' => 'Knee 3-pack', 'sessions_total' => 3], $this->therapist);
        $encounter = app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->therapist, null, 'physiotherapy');
        $physio = app(PhysioRecord::class);
        $physio->completeSession($physio->openSession($treatment, $encounter, $this->therapist, $this->therapistUser), $package->id, $this->therapist, $this->therapistUser);
        app(EncounterWorkspace::class)->autosave($encounter->fresh(), ['chief_complaint' => 'Knee pain'], $encounter->fresh()->lock_version ?? 0);
        app(EncounterWorkspace::class)->finalize($encounter->fresh(), $this->therapist);

        return $encounter->fresh();
    };
});

test('every kind of patient message is queued for WhatsApp only, and with WhatsApp off nothing goes anywhere', function () {
    ($this->everything)();

    $queued = ($this->messages)();
    expect($queued->map(fn (Notification $n) => $n->template->code)->unique()->values()->all())
        ->toContain('checkin_confirmation', 'queue_turn', 'appointment_confirmed', 'appointment_rescheduled', 'appointment_missed', 'appointment_cancelled', 'bill_invoice', 'feedback_request', 'physio_next_session')
        ->and($queued->pluck('channel')->unique()->values()->all())->toBe(['whatsapp']);

    ($this->dispatchAll)();

    $after = ($this->messages)();
    expect($after->pluck('channel')->unique()->values()->all())->toBe(['whatsapp'])
        ->and($after->whereIn('status', ['sent', 'delivered', 'read', 'pending', 'processing'])->count())->toBe(0)
        ->and($after->where('status', NotificationService::SKIPPED)->pluck('failed_reason')->filter()->count())->toBe($after->where('status', NotificationService::SKIPPED)->count())
        ->and($after->whereNotNull('sent_at')->count())->toBe(0);
    Http::assertNothingSent();
});

test('a WhatsApp number that is down leaves each message with its reason and sends nothing another way', function () {
    ClinicWhatsAppSettings::query()->withoutGlobalScopes()->create(['clinic_id' => $this->f->clinic->id, 'enabled' => true, 'mode' => 'own',
        'automations' => collect(array_keys((array) config('clinic_whatsapp.automations')))->mapWithKeys(fn ($code) => [$code => true])->all()]);
    // The clinic's own number exists but has been switched off; the shared number must not be used in its place.
    WhatsAppConnection::create(['mode' => WhatsAppConnection::SHARED, 'label' => 'OralCares common', 'display_phone_number' => '919000000001', 'phone_number_id' => 'PN-SHARED', 'business_account_id' => 'WABA-1', 'access_token' => 'EAA-shared', 'status' => 'active']);

    ($this->everything)();
    ($this->dispatchAll)();

    $after = ($this->messages)();
    expect($after->pluck('channel')->unique()->values()->all())->toBe(['whatsapp'])
        ->and($after->whereIn('status', ['sent', 'delivered', 'read', 'pending', 'processing'])->count())->toBe(0)
        ->and(ClinicWhatsAppMessage::query()->withoutGlobalScopes()->where('clinic_id', $this->f->clinic->id)->whereNotNull('whatsapp_connection_id')->count())->toBe(0);
    Http::assertNothingSent();
});

test('a message an older release queued for SMS is never sent by SMS', function () {
    ($this->everything)();
    $old = ($this->messages)()->first();
    Notification::query()->whereKey($old->id)->update(['channel' => 'sms', 'status' => 'pending', 'scheduled_at' => null]);

    // While it waits, no screen shows it as waiting on SMS.
    $shown = collect(app(Patient360Sections::class)->communications($this->patient, $this->therapistUser, 1)['data'])->firstWhere('id', $old->id);
    expect($shown['channel'] ?? 'whatsapp')->toBe('whatsapp');

    ($this->dispatchAll)();

    expect(Notification::query()->find($old->id))->channel->toBe('whatsapp')->status->toBe(NotificationService::SKIPPED)->sent_at->toBeNull();
});

test('SMS and other channels are refused at the door for patients', function () {
    $template = app(TemplateService::class)->createTemplate($this->f->clinic, 'Any', 'any', 'Any', 'Any');

    foreach (['sms', 'email', 'in_app'] as $channel) {
        expect(fn () => app(NotificationService::class)->queueNotification($this->f->clinic, null, 'patient', $this->patient->id, $channel, 'medium', $template, []))
            ->toThrow(InvalidArgumentException::class);
    }
    expect(($this->messages)()->count())->toBe(0);
});

test('the visit screen says a message WhatsApp cannot carry is not sent', function () {
    $encounter = ($this->everything)();

    $automation = app(VisitAutomation::class)->for($encounter);

    expect(array_values(array_unique($automation['channels'])))->toBe(['off'])
        // Messages still waiting are not shown as going on WhatsApp while WhatsApp cannot carry them.
        ->and($automation['sent'])->not->toBeEmpty()
        ->and(collect($automation['sent'])->pluck('channel')->unique()->values()->all())->toBe(['off']);

    // The patient's message list says the same of each one still waiting.
    $waiting = collect(app(Patient360Sections::class)->communications($this->patient, $this->therapistUser, 1)['data'])
        ->whereIn('status', ['queued', 'scheduled']);

    expect($waiting)->not->toBeEmpty()
        ->and($waiting->pluck('failed_reason')->unique()->values()->all())->toBe(['WhatsApp cannot send it now, so it will not go unless that changes.']);
});

test('a record an older release marked delivered by SMS is kept as it is and never shown as sent', function () {
    $encounter = ($this->everything)();
    // What the first release wrote for every channel, although it sent nothing.
    Notification::query()->where('clinic_id', $this->f->clinic->id)->update(['channel' => 'sms', 'status' => 'delivered', 'sent_at' => now()]);
    $records = ($this->messages)()->count();

    $visit = collect(app(VisitAutomation::class)->for($encounter)['sent']);
    $history = collect(app(Patient360Sections::class)->communications($this->patient, $this->therapistUser, 1)['data']);

    expect($visit)->not->toBeEmpty()
        ->and($visit->pluck('status')->unique()->values()->all())->toBe(['skipped'])
        ->and($visit->pluck('channel')->unique()->values()->all())->toBe(['off'])
        ->and($history)->not->toBeEmpty()
        ->and($history->pluck('status')->unique()->values()->all())->toBe(['simulated']);

    $asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $asOwner()->get(route('clinic.messages.index', ['view' => 'sent']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('counts.sent', 0)->has('messages.data', 0));
    $asOwner()->get(route('clinic.appointments.reminders'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('counts.sent', 0)->where('counts.failed', fn (int $failed) => $failed > 0)
            ->where('rows.0.status', 'failed')->where('rows.0.sent_at', null)->where('rows.0.reason', PatientMessaging::NEVER_SENT));

    // Only what is shown changed: every record still says what it said.
    expect(Notification::query()->where('clinic_id', $this->f->clinic->id)->where('channel', 'sms')->where('status', 'delivered')->whereNotNull('sent_at')->count())
        ->toBe($records);
});

test('no clinic screen says a patient will be messaged by SMS', function () {
    // Allowed: spelling the word out on an old record, and saying it is not used.
    $offending = collect([...File::allFiles(resource_path('js/pages/ClinicPortal')), ...File::allFiles(resource_path('js/clinic'))])
        ->flatMap(fn ($file) => collect(explode("\n", $file->getContents()))
            ->filter(fn (string $line) => preg_match('/\bSMS\b/', $line) === 1 && preg_match('#ACRONYMS|not used|^\s*(//|/\*|\*)#', $line) !== 1)
            ->map(fn (string $line) => $file->getRelativePathname().': '.trim($line)))
        ->values()->all();

    expect($offending)->toBe([]);
});

test('no application code queues or sends SMS', function () {
    // The places that may name it: refusing it, reading old records that have it, and hiding it from choices.
    $allowed = [
        'Services/NotificationService.php', 'Models/PatientProfile.php', 'Http/Controllers/Clinic/PatientController.php',
        'Shared/Notification/Enums/NotificationChannel.php', 'Services/Patient/Patient360/Patient360Sections.php',
        // The payment link is told NOT to text or e-mail the patient; the menu search accepts the word.
        'Services/Payments/Gateways/RazorpayGateway.php', 'Support/ClinicNavigation.php',
    ];
    $offending = collect(File::allFiles(app_path()))
        ->filter(fn ($file) => preg_match('/[\'"]sms[\'"]|NotificationChannel::SMS|SmsChannel/i', $file->getContents()) === 1)
        ->map(fn ($file) => str_replace('\\', '/', $file->getRelativePathname()))
        ->reject(fn (string $path) => in_array($path, $allowed, true))->values()->all();

    expect($offending)->toBe([]);
});
