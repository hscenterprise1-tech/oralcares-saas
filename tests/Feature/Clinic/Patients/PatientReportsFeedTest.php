<?php

use App\ClinicRole;
use App\Models\AttachedDocument;
use App\Models\ClinicalOrderItem;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Services\Clinical\EncounterWorkspace;
use App\Services\ClinicalOrderService;
use App\Services\LaboratoryCaseService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ReceptionFixture;

/*
 * One list of a patient's reports and documents: X-rays and their reports, lab reports, dental lab cases, prescriptions and
 * files, each only for whoever may read that kind, each file listed once, under the report it belongs to.
 */

beforeEach(function () {
    Storage::fake('private');
    $this->travelTo(CarbonImmutable::parse('2026-10-02 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('reports-feed');
    $this->f->clinic->update(['specialties' => ['dental']]);
    $plan = CompanyPlan::factory()->create();
    $plan->features()->sync(collect(['patients', 'appointments', 'billing', 'xray'])->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
    CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'company_plan_id' => $plan->id]);
    [$this->doctorUser, $this->doctorSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->me = $this->f->doctor('Dr. Me', $this->doctorUser);
    $this->patient = $this->f->patient('Rahul', 'Sharma', ['current_practitioner_id' => $this->me->id]);
    $this->encounter = app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->me);
    $this->asDoctor = fn () => $this->actingAs($this->doctorUser)->withSession($this->doctorSession);
    $this->feed = fn (callable $as, array $query = [], ?int $patient = null) => $as()->getJson('/clinic/patients/'.($patient ?? $this->patient->id).'/360/documents?'.http_build_query(['feed' => 1, ...$query]));
    $this->order = fn (string $category, string $name, ?string $site = null) => app(ClinicalOrderService::class)
        ->placeOrder($this->encounter, ['priority' => 'routine'], [['item_name' => $name, 'category' => $category, 'body_site' => $site]], $this->me)
        ->items()->withoutGlobalScopes()->sole();
    $this->file = fn (array $attributes = []) => AttachedDocument::create($attributes + [
        'clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'uploaded_by' => $this->doctorUser->id, 'file_name' => 'scan.png',
        'file_path' => 'documents/scan-'.uniqid().'.png', 'file_size_bytes' => 2048, 'document_type' => 'other', 'scan_status' => 'clean',
    ]);
});

test('the list brings every kind of report together, newest first, with each file listed once under its report', function () {
    $xray = ($this->order)('imaging', 'IOPA', '36');
    app(ClinicalOrderService::class)->recordResult($xray, $this->me, ['summary' => 'Radiolucency at 36 apex']);
    // Corrected before review: the first wording is kept as an earlier version.
    app(ClinicalOrderService::class)->recordResult($xray->fresh(), $this->me, ['summary' => 'Periapical lesion at 36']);
    ($this->file)(['clinical_order_item_id' => $xray->id, 'encounter_id' => $this->encounter->id, 'document_type' => 'xray', 'tooth_numbers' => [36], 'file_name' => 'iopa-36.png']);
    $lab = ($this->order)('lab', 'HbA1c');
    app(ClinicalOrderService::class)->recordResult($lab, $this->me, ['summary' => 'Controlled', 'values' => [['name' => 'HbA1c', 'value' => '5.9', 'unit' => '%']]]);
    ($this->file)(['document_type' => 'id_proof', 'file_name' => 'aadhaar.pdf', 'file_path' => 'documents/a.pdf']);
    $case = app(LaboratoryCaseService::class)->order($this->encounter, $this->me, ['teeth' => [26], 'restoration' => 'Zirconia crown']);

    $response = ($this->feed)($this->asDoctor)->assertOk();
    $rows = collect($response->json('data'))->keyBy('key');

    // One entry for the X-ray, carrying its file and its tooth; the file is not listed again on its own.
    $entry = $rows["item-{$xray->id}"];
    expect($entry['source'])->toBe('xray')->and($entry['summary'])->toBe('Periapical lesion at 36')
        ->and(array_column($entry['files'], 'name'))->toBe(['iopa-36.png'])->and($entry['teeth'])->toBe([36])
        ->and($entry['versions'])->toHaveCount(1)->and($entry['versions'][0]['summary'])->toBe('Radiolucency at 36 apex')
        ->and($entry['visit']['number'])->toBe($this->encounter->encounter_number)
        ->and($entry['status']['label'])->toBe('Report in, not yet reviewed')
        ->and($rows->filter(fn (array $row) => $row['kind'] === 'file' && $row['title'] === 'iopa-36.png'))->toHaveCount(0);
    expect($rows["item-{$lab->id}"])->toMatchArray(['source' => 'lab', 'summary' => 'Controlled'])
        ->and($rows["item-{$lab->id}"]['values'][0])->toMatchArray(['name' => 'HbA1c', 'value' => '5.9'])
        ->and($rows->first(fn (array $row) => $row['title'] === 'aadhaar.pdf')['source'])->toBe('other')
        ->and($rows["lab-{$case->id}"])->toMatchArray(['source' => 'dental_lab', 'teeth' => [26]])
        ->and($response->json('counts'))->toMatchArray(['xray' => 1, 'lab' => 1, 'dental_lab' => 1, 'other' => 1])
        ->and($response->json('upload.url'))->toContain("/clinic/patients/{$this->patient->id}/documents");

    // Filtering by kind narrows the list and its pages, and the counts stay those of the whole.
    $filtered = ($this->feed)($this->asDoctor, ['source' => 'lab'])->assertOk();
    expect(array_column($filtered->json('data'), 'key'))->toBe(["item-{$lab->id}"])->and($filtered->json('meta.total'))->toBe(1)->and($filtered->json('counts.xray'))->toBe(1);
});

test('a file that is still being scanned is listed without a way to open it', function () {
    ($this->file)(['scan_status' => 'pending', 'file_name' => 'new.pdf', 'file_path' => 'documents/new.pdf', 'document_type' => 'medical_report']);

    $row = collect(($this->feed)($this->asDoctor)->assertOk()->json('data'))->firstWhere('title', 'new.pdf');

    expect($row['status']['label'])->toBe('Being scanned')->and($row['files'][0])->toMatchArray(['preview_url' => null, 'download_url' => null]);
});

test('the front desk sees its own papers and not the clinical reports', function () {
    $xray = ($this->order)('imaging', 'IOPA', '36');
    app(ClinicalOrderService::class)->recordResult($xray, $this->me, ['summary' => 'Periapical lesion']);
    ($this->file)(['clinical_order_item_id' => $xray->id, 'document_type' => 'xray', 'file_name' => 'iopa.png']);
    ($this->file)(['document_type' => 'medical_report', 'file_name' => 'discharge.pdf', 'file_path' => 'documents/d.pdf']);
    ($this->file)(['document_type' => 'id_proof', 'file_name' => 'aadhaar.pdf', 'file_path' => 'documents/a.pdf']);
    [$desk, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);

    $json = ($this->feed)(fn () => $this->actingAs($desk)->withSession($session))->assertOk()->json();

    expect(array_column($json['data'], 'title'))->toBe(['aadhaar.pdf'])->and(json_encode($json))->not->toContain('Periapical')->not->toContain('iopa.png')->not->toContain('discharge.pdf')
        ->and($json['counts']['xray'])->toBe(0);
});

test('billing staff, who have no document section, are refused the list', function () {
    [$billing, $session] = $this->f->memberWithRole(ClinicRole::BillingStaff);

    ($this->feed)(fn () => $this->actingAs($billing)->withSession($session))->assertForbidden();
});

test('a patient of another clinic cannot be listed', function () {
    $other = ReceptionFixture::make('reports-feed-other');
    $stranger = $other->patient('Other', 'Person');

    expect([403, 404])->toContain(($this->feed)($this->asDoctor, [], $stranger->id)->getStatusCode());
});

test('the list is read-only: it moves no order and creates no file', function () {
    $xray = ($this->order)('imaging', 'IOPA', '36');
    $before = [ClinicalOrderItem::query()->withoutGlobalScopes()->count(), AttachedDocument::query()->withoutGlobalScopes()->count(), $xray->fresh()->status];

    ($this->feed)($this->asDoctor)->assertOk();
    ($this->feed)($this->asDoctor, ['source' => 'xray', 'page' => 2])->assertOk();

    expect([ClinicalOrderItem::query()->withoutGlobalScopes()->count(), AttachedDocument::query()->withoutGlobalScopes()->count(), $xray->fresh()->status])->toBe($before);
});

test('the same file sent twice, or by a retry, is filed once, and the list shows it once', function () {
    Storage::fake('quarantine');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $send = fn (string $type) => ($this->asDoctor)()->post("/clinic/patients/{$this->patient->id}/documents", [
        'document' => UploadedFile::fake()->createWithContent('bitewing.png', $png), 'document_type' => $type,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $send('medical_report');
    $send('medical_report');
    expect(AttachedDocument::query()->withoutGlobalScopes()->where('patient_id', $this->patient->id)->count())->toBe(1);

    // The same picture filed as another kind is a different record, not a duplicate.
    $send('other');
    expect(AttachedDocument::query()->withoutGlobalScopes()->where('patient_id', $this->patient->id)->count())->toBe(2)
        ->and(count(Storage::disk('private')->allFiles()))->toBe(2)
        ->and(($this->feed)($this->asDoctor)->json('counts'))->toMatchArray(['clinical' => 1, 'other' => 1]);
});
