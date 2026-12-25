<?php

use App\ClinicRole;
use App\Models\AttachedDocument;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * A doctor marks an X-ray as seen. Until then it is listed, and counted, as waiting.
 */

beforeEach(function () {
    $this->f = ReceptionFixture::make('xray-review');
    $this->subscribe = function (ReceptionFixture $fixture): void {
        $plan = CompanyPlan::factory()->create();
        $plan->features()->sync(collect(['patients', 'appointments', 'billing', 'xray'])->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
        CompanySubscription::factory()->create(['clinic_id' => $fixture->clinic->id, 'company_plan_id' => $plan->id]);
    };
    ($this->subscribe)($this->f);
    [$this->doctorUser, $this->doctorSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    $me = $this->f->doctor('Dr. Me', $this->doctorUser);
    $this->xray = AttachedDocument::create([
        'clinic_id' => $this->f->clinic->id, 'patient_id' => $this->f->patient('Xra', 'Yed', ['current_practitioner_id' => $me->id])->id, 'uploaded_by' => $this->f->owner->id,
        'file_name' => 'opg.png', 'file_path' => 'x/opg.png', 'file_size_bytes' => 10, 'document_type' => 'xray', 'scan_status' => AttachedDocument::SCAN_CLEAN,
    ]);
    $this->asDoctor = fn () => $this->actingAs($this->doctorUser)->withSession($this->doctorSession);
});

test('an X-ray waits until a doctor marks it seen, and keeps that doctor\'s name', function () {
    ($this->asDoctor)()->get(route('clinic.imaging.index', ['waiting' => 1]))->assertInertia(fn (Assert $page) => $page->where('waiting_count', 1)->has('files.data', 1));

    ($this->asDoctor)()->post(route('clinic.imaging.reviewed', $this->xray->id))->assertSessionHasNoErrors();
    $this->actingAs($this->f->owner)->withSession($this->f->session)->post(route('clinic.imaging.reviewed', $this->xray->id));

    expect($this->xray->fresh()->reviewed_by)->toBe($this->doctorUser->id);
    ($this->asDoctor)()->get(route('clinic.imaging.index', ['waiting' => 1]))->assertInertia(fn (Assert $page) => $page->where('waiting_count', 0)->has('files.data', 0));
});

test('reception cannot mark it, and another clinic cannot find it', function () {
    [$desk, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $this->actingAs($desk)->withSession($session)->post(route('clinic.imaging.reviewed', $this->xray->id))->assertForbidden();

    $other = ReceptionFixture::make('xray-review-other');
    ($this->subscribe)($other);
    $this->actingAs($other->owner)->withSession($other->session)->post(route('clinic.imaging.reviewed', $this->xray->id))->assertNotFound();

    expect($this->xray->fresh()->reviewed_at)->toBeNull();
});
