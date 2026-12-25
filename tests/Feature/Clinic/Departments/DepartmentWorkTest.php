<?php

use App\BranchStatus;
use App\ClinicMembershipStatus;
use App\ClinicPermission;
use App\ClinicRole;
use App\LabCaseStatus;
use App\Models\AttachedDocument;
use App\Models\Branch;
use App\Models\ClinicalOrder;
use App\Models\ClinicalOrderItem;
use App\Models\ClinicMembership;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\LabOrder;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Services\Clinical\Departments;
use App\Services\Clinical\EncounterWorkspace;
use App\Services\ClinicalOrderService;
use App\Services\ClinicContext;
use App\Services\LaboratoryCaseService;
use App\Services\LaboratoryWorkflowService;
use App\Services\Staff\ClinicCustomAccess;
use App\Shared\Notification\Models\EnterpriseNotification;
use App\UserType;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ReceptionFixture;

/*
 * X-ray, diagnostic lab and dental lab work: one order lifecycle, worked by the doctor, by the clinic's own department or by an
 * outside provider, as the clinic has chosen.
 */

beforeEach(function () {
    Storage::fake('private');
    $this->travelTo(CarbonImmutable::parse('2026-10-02 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('departments');
    $this->f->clinic->update(['specialties' => ['dental']]);
    // The plan carries the X-ray feature (a capability a plan has to grant).
    $plan = CompanyPlan::factory()->create();
    $plan->features()->sync(collect(['patients', 'appointments', 'billing', 'xray'])->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
    CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'company_plan_id' => $plan->id]);
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->doctorUser = $user;
    $this->me = $this->f->doctor('Dr. Me', $user);
    $this->asDoctor = fn () => $this->actingAs($user)->withSession($session);
    $this->patient = $this->f->patient('Rahul', 'Sharma');
    $this->encounter = app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->me);
    $this->mode = fn (string $department, string $mode, ?string $provider = null) => app(Departments::class)->set($this->f->clinic, $department, $mode, $provider);
    $this->order = fn (string $category, string $name, ?string $site = null) => app(ClinicalOrderService::class)
        ->placeOrder($this->encounter, ['priority' => 'routine'], [['item_name' => $name, 'category' => $category, 'body_site' => $site]], $this->me)
        ->items()->withoutGlobalScopes()->sole();

    // A member whose role holds one department's permission and nothing else.
    $this->operator = function (string $permission, ?Branch $branch = null) {
        $branch ??= $this->f->branch;
        $user = User::factory()->create(['user_type' => UserType::ClinicUser]);
        $membership = ClinicMembership::factory()->create(['clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'has_all_branches_access' => false, 'status' => ClinicMembershipStatus::Active]);
        $membership->assignBranch($branch);
        $access = app(ClinicCustomAccess::class);
        $role = $access->create($this->f->clinic, 'Only '.$permission.' '.$user->id, null, $this->f->owner);
        $access->setPermission($role, ClinicPermission::from($permission), true, $this->f->owner);
        $access->assign($membership, [$role->id], $this->f->owner);
        $session = [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $branch->id];

        return fn () => $this->actingAs($user)->withSession($session);
    };
});

test('a one-doctor clinic works every order itself, and no department list is shown', function () {
    $xray = ($this->order)('imaging', 'IOPA', '36');
    $base = "/clinic/orders/{$xray->clinical_order_id}/items/{$xray->id}";

    ($this->asDoctor)()->post("{$base}/result", ['summary' => 'Periapical lesion at 36'])->assertRedirect()->assertSessionHasNoErrors();
    ($this->asDoctor)()->post("{$base}/review", ['note' => 'Plan root canal'])->assertRedirect()->assertSessionHasNoErrors();

    expect($xray->fresh()->status)->toBe(ClinicalOrderItem::REVIEWED);
    ($this->asDoctor)()->get('/clinic/department-work')->assertForbidden();
});

test('the X-ray department takes the image, the file is linked to patient, visit and tooth, and the doctor is told', function () {
    ($this->mode)(Departments::IMAGING, Departments::INTERNAL);
    $item = ($this->order)('imaging', 'IOPA', '36');
    $lab = ($this->order)('lab', 'CBC');
    $xrayDesk = ($this->operator)('imaging.manage');

    $page = $xrayDesk()->get('/clinic/department-work')->assertOk()->viewData('page')['props'];
    expect($page['tabs'])->toHaveCount(1)
        ->and(collect($page['items'])->pluck('id')->all())->toBe([$item->id])
        ->and($page['items'][0]['patient'])->toHaveKeys(['name', 'uhid', 'age', 'gender'])->not->toHaveKeys(['phone', 'medical_notes']);

    // No record, orders page or money for someone who only takes images.
    $xrayDesk()->get("/clinic/patients/{$this->patient->id}")->assertForbidden();
    $xrayDesk()->get('/clinic/orders')->assertForbidden();
    $xrayDesk()->get('/clinic/billing')->assertForbidden();
    $xrayDesk()->post("/clinic/department-work/items/{$lab->id}/complete", ['summary' => 'x'])->assertForbidden();

    $xrayDesk()->post("/clinic/department-work/items/{$item->id}/start")->assertRedirect()->assertSessionHasNoErrors();
    $xrayDesk()->post("/clinic/department-work/items/{$item->id}/complete", [])->assertSessionHasErrors('summary');
    expect($item->fresh()->status)->toBe(ClinicalOrderItem::COLLECTED);

    $file = UploadedFile::fake()->createWithContent('iopa.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    $xrayDesk()->post("/clinic/department-work/items/{$item->id}/complete", ['files' => [$file]])->assertRedirect()->assertSessionHasNoErrors();
    $xrayDesk()->post("/clinic/department-work/items/{$item->id}/complete", ['files' => [$file]])->assertRedirect()->assertSessionHasNoErrors();

    $document = AttachedDocument::withoutGlobalScopes()->where('clinical_order_item_id', $item->id)->sole();
    expect($item->fresh()->status)->toBe(ClinicalOrderItem::RESULTED)
        ->and([$document->patient_id, $document->clinic_id, $document->encounter_id, $document->document_type, $document->tooth_numbers])
        ->toBe([$this->patient->id, $this->f->clinic->id, $this->encounter->id, 'xray', [36]])
        ->and(EnterpriseNotification::query()->where('notifiable_id', $this->doctorUser->id)->where('title', 'A result has arrived')->count())->toBeGreaterThan(0);

    ($this->asDoctor)()->post("/clinic/orders/{$item->clinical_order_id}/items/{$item->id}/review", [])->assertRedirect()->assertSessionHasNoErrors();
    $xrayDesk()->post("/clinic/department-work/items/{$item->id}/complete", ['summary' => 'late change'])->assertSessionHasErrors('summary');
    expect($item->fresh()->status)->toBe(ClinicalOrderItem::REVIEWED);
});

test('the X-ray operator calls the patient, the call is recorded and the desk told each time, and only until the work starts', function () {
    ($this->mode)(Departments::IMAGING, Departments::INTERNAL);
    $item = ($this->order)('imaging', 'IOPA', '36');
    $lab = ($this->order)('lab', 'CBC');
    [$desk] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $xrayDesk = ($this->operator)('imaging.manage');
    $call = fn () => $xrayDesk()->post("/clinic/department-work/items/{$item->id}/call");

    $call()->assertRedirect()->assertSessionHasNoErrors();
    $call()->assertRedirect()->assertSessionHasNoErrors();

    $row = collect($xrayDesk()->get('/clinic/department-work')->assertOk()->viewData('page')['props']['items'])->firstWhere('id', $item->id);
    expect($item->fresh()->status)->toBe(ClinicalOrderItem::ORDERED)
        ->and($item->fresh()->details['called']['count'])->toBe(2)
        ->and($row['called']['count'])->toBe(2)->and($row['call_url'])->toContain("/items/{$item->id}/call")
        ->and(EnterpriseNotification::query()->where('notifiable_id', $desk->id)->where('title', 'X-ray is calling a patient')->count())->toBe(2)
        ->and(SecurityAuditLog::query()->where('event', 'department.patient_called')->count())->toBe(2);

    // Once the work has started there is nobody left to call; another department's member cannot call this one's patient.
    $xrayDesk()->post("/clinic/department-work/items/{$item->id}/start")->assertRedirect();
    $call()->assertStatus(422);
    ($this->operator)('diagnostics.manage')()->post("/clinic/department-work/items/{$item->id}/call")->assertForbidden();
    expect(collect($xrayDesk()->get('/clinic/department-work')->viewData('page')['props']['items'])->firstWhere('id', $item->id)['call_url'])->toBeNull();
    expect($lab->fresh()->details['called'] ?? null)->toBeNull();
});
test('the diagnostic lab enters a result, and a referral outside carries the provider\'s name until its report is filed', function () {
    ($this->mode)(Departments::LAB, Departments::INTERNAL);
    $item = ($this->order)('lab', 'CBC');
    $labDesk = ($this->operator)('diagnostics.manage');
    $labDesk()->post("/clinic/department-work/items/{$item->id}/complete", ['summary' => 'Haemoglobin low', 'is_abnormal' => true])->assertRedirect()->assertSessionHasNoErrors();
    expect($item->fresh()->status)->toBe(ClinicalOrderItem::RESULTED)->and((bool) $item->result()->sole()->is_abnormal)->toBeTrue();

    ($this->mode)(Departments::IMAGING, Departments::EXTERNAL, 'City Scan Centre');
    $scan = ($this->order)('imaging', 'CBCT');
    expect($scan->external_provider)->toBe('City Scan Centre');
    ($this->operator)('imaging.manage')()->get('/clinic/department-work')->assertOk()->assertInertia(fn ($page) => $page->where('tab', null));
    ($this->asDoctor)()->post("/clinic/orders/{$scan->clinical_order_id}/items/{$scan->id}/result", ['summary' => 'Report received'])->assertRedirect()->assertSessionHasNoErrors();
});

test('a department that is not available cannot be ordered from, and the same order is not placed twice', function () {
    ($this->mode)(Departments::LAB, Departments::NONE);
    expect(fn () => ($this->order)('lab', 'CBC'))->toThrow(InvalidArgumentException::class);

    ($this->order)('imaging', 'IOPA', '36');
    expect(fn () => ($this->order)('imaging', 'iopa', '36'))->toThrow(DomainException::class)
        ->and(ClinicalOrder::withoutGlobalScopes()->where('encounter_id', $this->encounter->id)->count())->toBe(1);

    ($this->mode)(Departments::DENTAL_LAB, Departments::NONE);
    expect(fn () => app(LaboratoryCaseService::class)->order($this->encounter, $this->me, ['teeth' => [26], 'restoration' => 'Crown']))->toThrow(DomainException::class);
});

test('the dental lab moves a case along after the consultation is signed', function () {
    ($this->mode)(Departments::DENTAL_LAB, Departments::INTERNAL);
    $case = app(LaboratoryCaseService::class)->order($this->encounter, $this->me, ['teeth' => [26], 'restoration' => 'Zirconia crown', 'shade' => 'A2', 'material' => 'Zirconia']);
    app(LaboratoryWorkflowService::class)->advance($case, 'send');
    $this->encounter->forceFill(['finalized_at' => now()])->saveQuietly();
    $lab = ($this->operator)('dental_lab.manage');
    $step = fn (string $name) => $lab()->post("/clinic/department-work/dental/{$case->id}/{$name}");

    expect($lab()->get('/clinic/department-work')->viewData('page')['props']['items'][0]['instructions'])->toContain('Shade: A2');
    foreach (['acknowledge', 'design', 'start', 'ready', 'dispatch'] as $name) {
        $step($name)->assertRedirect()->assertSessionHasNoErrors();
    }
    $step('fit')->assertStatus(404);

    expect(LabOrder::withoutGlobalScopes()->find($case->id)->status)->toBe(LabCaseStatus::Dispatched)
        ->and(EnterpriseNotification::query()->where('notifiable_id', $this->doctorUser->id)->whereIn('title', ['Lab work is ready', 'Lab work is on its way'])->count())->toBeGreaterThanOrEqual(2);
    app(LaboratoryWorkflowService::class)->advance($case->fresh(), 'receive');
    app(LaboratoryWorkflowService::class)->advance($case->fresh(), 'fit');
    expect($case->fresh()->status)->toBe(LabCaseStatus::Fitted);
});

test('a department member of another branch or clinic cannot see or touch the order', function () {
    ($this->mode)(Departments::IMAGING, Departments::INTERNAL);
    $item = ($this->order)('imaging', 'IOPA', '36');
    $other = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Other', 'status' => BranchStatus::Active]);
    $elsewhere = ($this->operator)('imaging.manage', $other);

    expect($elsewhere()->get('/clinic/department-work')->viewData('page')['props']['items'])->toBe([]);
    $elsewhere()->post("/clinic/department-work/items/{$item->id}/start")->assertNotFound();

    $mine = $this->f;
    $this->f = ReceptionFixture::make('departments-two');
    app(Departments::class)->set($this->f->clinic, Departments::IMAGING, Departments::INTERNAL, null);
    $stranger = ($this->operator)('imaging.manage');
    $stranger()->post("/clinic/department-work/items/{$item->id}/complete", ['summary' => 'x'])->assertNotFound();
    $this->f = $mine;
    expect($item->fresh()->status)->toBe(ClinicalOrderItem::ORDERED);
});

test('only someone who manages settings changes who does the work', function () {
    ($this->asDoctor)()->put('/clinic/admin/settings/departments', ['department' => 'imaging', 'mode' => 'internal'])->assertForbidden();
    $owner = $this->actingAs($this->f->owner)->withSession($this->f->session);
    $owner->get('/clinic/admin/settings/departments')->assertOk();
    $owner->put('/clinic/admin/settings/departments', ['department' => 'imaging', 'mode' => 'external', 'provider' => 'City Scan'])->assertRedirect()->assertSessionHasNoErrors();
    expect(app(Departments::class)->for($this->f->clinic)['imaging'])->toBe(['mode' => 'external', 'provider' => 'City Scan']);
});

test('the visit page shows this patient\'s orders at the doctor\'s branches and offers only departments the clinic has', function () {
    ($this->mode)(Departments::LAB, Departments::NONE);
    $here = ($this->order)('imaging', 'IOPA', '36');
    $there = ($this->order)('imaging', 'OPG');
    $other = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Other', 'status' => BranchStatus::Active]);
    ClinicalOrder::withoutGlobalScopes()->whereKey($there->clinical_order_id)->update(['branch_id' => $other->id]);
    ClinicMembership::withoutGlobalScopes()->where('user_id', $this->doctorUser->id)->update(['has_all_branches_access' => false]);
    ClinicMembership::withoutGlobalScopes()->where('user_id', $this->doctorUser->id)->sole()->assignBranch($this->f->branch);

    $orders = ($this->asDoctor)()->get("/clinic/consultations/{$this->encounter->id}")->assertOk()->viewData('page')['props']['dental']['orders'];

    expect(collect($orders['items'])->pluck('id')->all())->toBe([$here->id])
        ->and(collect($orders['categories'])->pluck('key')->all())->toContain('imaging')->not->toContain('lab')
        ->and($orders['url'])->not->toBeNull();
});

test('a lab member\'s dashboard is their own work: counts and a list, only for a department the clinic runs itself', function () {
    ($this->mode)(Departments::LAB, Departments::INTERNAL);
    $cbc = ($this->order)('lab', 'CBC');
    ($this->order)('lab', 'Blood sugar');
    ($this->order)('imaging', 'IOPA', '36');
    $lab = ($this->operator)('diagnostics.manage');
    $dashboard = function () use ($lab) {
        $result = [];
        $lab()->get('/clinic/dashboard')->assertOk()->assertInertia(function ($page) use (&$result) {
            $result = $page->toArray()['props'];
            $page->loadDeferredProps(function ($reload) use (&$result) {
                $result['widgets'] = $reload->toArray()['props']['widgets'];
            });
        });

        return $result;
    };

    $props = $dashboard();
    expect($props['widgets']['dept_waiting']['value'])->toBe(2)
        ->and($props['widgets']['dept_started']['value'])->toBe(0)
        ->and(collect($props['widgets']['dept_work']['rows'])->pluck('secondary')->sort()->values()->all())->toBe(['Blood sugar', 'CBC'])
        // No clinical widgets, no money, and the X-ray order is not theirs.
        ->and(array_keys($props['widgets']))->not->toContain('revenue_today', 'my_patients', 'imaging_pending')
        ->and(json_encode($props['widgets']))->not->toContain('IOPA');

    $lab()->post("/clinic/department-work/items/{$cbc->id}/start")->assertRedirect();
    expect($dashboard()['widgets']['dept_started']['value'])->toBe(1);

    // Where the doctor does the lab work, the member has no department widgets.
    ($this->mode)(Departments::LAB, Departments::DOCTOR);
    expect(array_keys($dashboard()['widgets']))->not->toContain('dept_waiting', 'dept_work');
});

test('the owner and the doctor never get the departments\' widgets by default, and a doctor lands on My Day', function () {
    ($this->mode)(Departments::LAB, Departments::INTERNAL);
    $owner = $this->actingAs($this->f->owner)->withSession($this->f->session);
    $layout = collect($owner->get('/clinic/dashboard')->assertOk()->viewData('page')['props']['layout']);
    expect($layout->whereIn('id', ['dept_waiting', 'dept_work'])->pluck('hidden')->all())->toBe([true, true]);

    ($this->asDoctor)()->get(route('dashboard'))->assertRedirect(route('clinic.consultations.index'));
    ($this->asDoctor)()->get('/clinic/consultations')->assertOk()->assertInertia(fn ($page) => $page->component('ClinicPortal/Today/Index', false)->has('results')->has('follow_ups')->has('covering'));
});

test('a plan without the X-ray feature has no X-ray department to work', function () {
    ($this->mode)(Departments::IMAGING, Departments::INTERNAL);
    ($this->order)('imaging', 'IOPA', '36');
    $desk = ($this->operator)('imaging.manage');
    $desk()->get('/clinic/department-work')->assertOk();

    CompanySubscription::query()->where('clinic_id', $this->f->clinic->id)->delete();
    $desk()->get('/clinic/department-work')->assertForbidden();
});
