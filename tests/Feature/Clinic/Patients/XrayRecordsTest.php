<?php

use App\ClinicRole;
use App\Models\AttachedDocument;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\SecurityAuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ReceptionFixture;

/*
 * X-ray records ride the patient documents pipeline (scan, private disk, clinical-role policy, audit); what this
 * adds is the plan capability, the teeth each image shows, and the same authorized route for the viewer.
 */

function xrayPlan($clinic, array $features): void
{
    $plan = CompanyPlan::factory()->create();
    $plan->features()->sync(collect($features)->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
    CompanySubscription::factory()->create(['clinic_id' => $clinic->id, 'company_plan_id' => $plan->id]);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    Storage::fake('private');
    $this->f = ReceptionFixture::make('xray-clinic');
    $this->patient = $this->f->patient('Asha', 'Rao');
    $this->owner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $this->upload = fn (array $extra = []) => ($this->owner)()->post("/clinic/patients/{$this->patient->id}/documents", [
        'document' => UploadedFile::fake()->create('opg.jpg', 200, 'image/jpeg'),
        'document_type' => 'xray',
        'tooth_numbers' => [16, 46],
        ...$extra,
    ]);
});

test('a plan with X-ray files an X-ray with its teeth and lists it as one', function () {
    xrayPlan($this->f->clinic, ['patients', 'xray']);

    ($this->upload)()->assertRedirect()->assertSessionHasNoErrors();

    $doc = AttachedDocument::sole();
    expect($doc->document_type)->toBe('xray')->and($doc->tooth_numbers)->toBe([16, 46]);
    Storage::disk('private')->assertExists($doc->file_path);
    expect(Storage::disk('public')->exists($doc->file_path))->toBeFalse();

    ($this->owner)()->getJson("/clinic/patients/{$this->patient->id}/360/documents")
        ->assertOk()
        ->assertJsonPath('data.0.is_xray', true)
        ->assertJsonPath('data.0.teeth', [16, 46])
        ->assertJsonFragment(['value' => 'xray']);
});

test('a plan without X-ray cannot file one and is not offered the type', function () {
    xrayPlan($this->f->clinic, ['patients']);

    ($this->upload)()->assertForbidden();
    expect(AttachedDocument::count())->toBe(0);

    ($this->owner)()->getJson("/clinic/patients/{$this->patient->id}/360/documents")
        ->assertOk()->assertJsonMissing(['value' => 'xray']);
});

test('tooth numbers must be real FDI numbers and the file must be an image or PDF', function () {
    xrayPlan($this->f->clinic, ['patients', 'xray']);

    ($this->upload)(['tooth_numbers' => [99]])->assertSessionHasErrors('tooth_numbers.0');
    ($this->upload)(['document' => UploadedFile::fake()->create('run.exe', 20, 'application/x-msdownload')])->assertSessionHasErrors('document');
    expect(AttachedDocument::count())->toBe(0);
});

test('an X-ray opens only for clinical roles, through the audited route, and never across clinics', function () {
    xrayPlan($this->f->clinic, ['patients', 'xray']);
    ($this->upload)();
    $doc = AttachedDocument::sole();
    $doc->update(['scan_status' => AttachedDocument::SCAN_CLEAN]);
    Storage::disk('private')->put($doc->file_path, 'img');
    $open = fn () => route('clinic.patients.documents.download', [$this->patient->id, $doc->id, 'inline' => 1]);

    ($this->owner)()->get($open())->assertOk();
    expect(SecurityAuditLog::where('event', 'document.previewed')->count())->toBe(1);

    [$desk, $deskSession] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $this->actingAs($desk)->withSession($deskSession)->get($open())->assertForbidden();
    [$biller, $billerSession] = $this->f->memberWithRole(ClinicRole::BillingStaff);
    $this->actingAs($biller)->withSession($billerSession)->get($open())->assertForbidden();

    $foreign = ReceptionFixture::make('other-xray-clinic');
    $this->actingAs($foreign->owner)->withSession($foreign->session)->get($open())->assertForbidden();
});
