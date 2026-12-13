<?php

use App\ClinicRole;
use App\Models\ConsentRecord;
use App\Models\PatientAlert;
use App\Models\PatientClinicalEntry;
use App\Services\Clinical\EncounterWorkspace;
use App\Services\ClinicalPrescriptionService;
use App\Services\Patient\Patient360\Patient360SectionPolicy;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-03 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make();
    $this->f->clinic->update(['specialties' => ['dental']]);
    $this->patient = $this->f->patient('Meera', 'Iyer', ['phone' => '9876501234']);
    [$this->doctorUser, $this->doctorSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    [$this->receptionUser, $this->receptionSession] = $this->f->memberWithRole(ClinicRole::Receptionist);
    [$this->billingUser, $this->billingSession] = $this->f->memberWithRole(ClinicRole::BillingStaff);
    $this->me = $this->f->doctor('Dr. Me', $this->doctorUser);
    $this->as = fn (string $who) => $this->actingAs($this->{"{$who}User"})->withSession($this->{"{$who}Session"});
    $this->page = fn (string $who) => ($this->as)($who)->get("/clinic/patients/{$this->patient->id}");
    $this->printables = fn (string $who) => ($this->as)($who)->getJson(route('clinic.patients.print-and-send', $this->patient))->assertOk();
    $this->book = fn () => $this->f->appointment($this->patient, $this->me, CarbonImmutable::parse('2026-10-05 11:00', 'Asia/Kolkata'));

    // The doctor has seen the patient, so they may write their medical history.
    $this->actingAs($this->doctorUser);
    $this->encounter = app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->me);
});

test('every role but a dentist gets the tabs of its own work, in the order it reads them', function () {
    ($this->page)('reception')->assertInertia(fn (Assert $p) => $p
        ->where('role_tabs', fn ($tabs) => collect($tabs)->pluck('key')->take(3)->all() === ['overview', 'visits', 'billing'])
        ->where('role_tabs', fn ($tabs) => ! collect($tabs)->pluck('key')->contains('clinical'))
        ->where('lens.fields.appointments', true));

    ($this->page)('billing')->assertInertia(fn (Assert $p) => $p
        ->where('role_tabs', fn ($tabs) => collect($tabs)->pluck('key')->take(2)->all() === ['overview', 'billing'])
        ->where('lens.fields.appointments', false)
        ->where('role_today', null));

    ($this->page)('doctor')->assertInertia(fn (Assert $p) => $p->where('role_tabs', null)->has('doctor_tabs', 6));
});

test('a tab with nothing open is left out', function () {
    expect(collect(Patient360SectionPolicy::roleTabsFor('billing', ['overview', 'billing']))->pluck('key')->all())->toBe(['overview', 'billing'])
        ->and(collect(Patient360SectionPolicy::roleTabsFor('owner', ['billing', 'clinical', 'overview']))->pluck('key')->all())->toBe(['overview', 'clinical', 'billing']);
});

test('print and send lists only what the role may open', function () {
    ($this->book)();
    app(ClinicalPrescriptionService::class)->issuePrescription($this->encounter, [], [['drug_name' => 'Amoxicillin', 'dosage' => '1 capsule', 'frequency' => 'TDS', 'duration' => '5 days']], $this->me);
    ($this->page)('reception')->assertInertia(fn (Assert $p) => $p->where('lens.fields.prescription_print', true));
    ($this->page)('billing')->assertInertia(fn (Assert $p) => $p->where('lens.fields.prescription_print', false));

    // The desk hands over a signed prescription; the visit summary stays with clinicians.
    $reception = collect(($this->printables)('reception')->json('print'))->pluck('key');
    expect($reception)->toContain('summary', 'appointment', 'prescription')->not->toContain('visit');

    $billing = collect(($this->printables)('billing')->json('print'))->pluck('key');
    expect($billing)->toContain('summary')->not->toContain('appointment', 'prescription', 'visit');

    $other = ReceptionFixture::make('other-clinic');
    $this->actingAs($other->owner)->withSession($other->session)->getJson(route('clinic.patients.print-and-send', $this->patient))->assertForbidden();
});

test('a message opens in this phone’s WhatsApp only when the patient has consented', function () {
    ($this->book)();
    $row = fn () => collect(($this->printables)('reception')->json('send'))->firstWhere('kind', 'appointment');

    // The clinic has no WhatsApp set up and requires consent, which is not recorded.
    expect($row())->phone_url->toBeNull()->needs_consent->toBeTrue()->blocked->not->toBeNull();

    $consent = ConsentRecord::create(['clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'consent_type' => 'whatsapp', 'status' => ConsentRecord::GRANTED, 'capture_method' => 'written', 'captured_at' => now()]);
    expect($row()['phone_url'])->toStartWith('https://wa.me/919876501234?text=')
        ->and($row()['needs_consent'])->toBeFalse();

    $consent->forceFill(['status' => ConsentRecord::REVOKED])->save();
    expect($row()['phone_url'])->toBeNull();
});

test('the appointment slip prints for the desk and not for billing', function () {
    $slip = route('clinic.patients.appointment-slip', $this->patient);
    ($this->as)('reception')->get($slip)->assertNotFound();

    ($this->book)();
    ($this->as)('reception')->get($slip)->assertOk()->assertSee('Meera')->assertSee('05 Oct 2026');
    ($this->as)('billing')->get($slip)->assertForbidden();
});

test('a clinician saves the whole medical history in one go', function () {
    $url = route('clinic.patients.medical-history.update', $this->patient);
    $labels = fn (string $kind) => PatientClinicalEntry::withoutGlobalScopes()->where('patient_id', $this->patient->id)->where('kind', $kind)
        ->where('status', PatientClinicalEntry::ACTIVE)->pluck('label')->all();

    $alerts = fn () => PatientAlert::query()->where('patient_id', $this->patient->id)->whereNull('resolved_at')->orderBy('id')->pluck('description')->all();

    ($this->as)('doctor')->put($url, [
        'conditions' => [['key' => 'diabetes', 'label' => 'Diabetes']],
        'medications' => [['label' => 'Metformin 500']],
        'allergies' => [['label' => 'Penicillin']],
        'alerts' => [['id' => null, 'text' => 'On blood thinner']],
        'blood_group' => 'B+',
        'notes' => 'Takes medicine after food.',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($labels('medication'))->toBe(['Metformin 500'])
        ->and($labels('allergy'))->toBe(['Penicillin'])
        ->and($labels('condition'))->toHaveCount(1)
        ->and($this->patient->fresh()->blood_group)->toBe('B+')
        ->and($alerts())->toContain('On blood thinner', 'Allergy: Penicillin');

    ($this->as)('doctor')->put($url, ['allergies' => [], 'no_known_allergy' => true, 'alerts' => []])->assertSessionHasNoErrors();

    expect($labels('allergy'))->toBe([])
        ->and($labels('medication'))->toBe(['Metformin 500'])
        ->and($this->patient->profile()->value('allergy_status'))->toBe('none_known')
        // What was removed stops warning; the condition still on record keeps its own alert.
        ->and($alerts())->toBe(['Diabetes']);
});

test('the front desk cannot write the medical history', function () {
    ($this->as)('reception')->put(route('clinic.patients.medical-history.update', $this->patient), ['allergies' => [['label' => 'Latex']]])->assertForbidden();

    expect(PatientClinicalEntry::withoutGlobalScopes()->where('patient_id', $this->patient->id)->count())->toBe(0);
});
