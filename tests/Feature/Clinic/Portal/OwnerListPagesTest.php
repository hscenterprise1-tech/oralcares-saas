<?php

use App\ClinicRole;
use App\Models\AttachedDocument;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\TreatmentPlan;
use App\Models\TreatmentRecord;
use App\PaymentMethod;
use App\Services\BillingService;
use App\Services\PaymentService;
use App\Services\Security\SecurityAudit;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/**
 * The clinic-wide pages added over existing records: treatment plans, X-rays,
 * money due by age, the activity log and the plan. Each shows only this
 * clinic's rows, and only to those who may read them.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('owner-lists');
    $this->other = ReceptionFixture::make('owner-lists-other');
    $this->subscribe = function (ReceptionFixture $fixture, array $features): void {
        $plan = CompanyPlan::factory()->create(['name' => 'Dental Standard']);
        $plan->features()->sync(collect($features)->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
        CompanySubscription::factory()->create(['clinic_id' => $fixture->clinic->id, 'company_plan_id' => $plan->id]);
    };
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
    $this->asRole = function (ClinicRole $role) {
        [$user, $session] = $this->f->memberWithRole($role);

        return $this->actingAs($user)->withSession($session);
    };
    $this->props = function (string $url): array {
        $props = [];
        ($this->asOwner)()->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$props) {
            $props = $page->toArray()['props'];
        });

        return $props;
    };
});

test('treatment plans are grouped by where they stand and never include another clinic', function () {
    ($this->subscribe)($this->f, ['patients', 'appointments', 'billing']);
    $plan = function (ReceptionFixture $fixture, string $status, float $price): TreatmentPlan {
        $patient = $fixture->patient('Anil', 'Rao');
        $made = TreatmentPlan::withoutGlobalScopes()->create(['clinic_id' => $fixture->clinic->id, 'patient_id' => $patient->id, 'title' => "Plan {$status}", 'status' => $status]);
        TreatmentRecord::withoutGlobalScopes()->create(['clinic_id' => $fixture->clinic->id, 'patient_id' => $patient->id, 'treatment_plan_id' => $made->id, 'code' => 'FILL', 'description' => 'Filling', 'status' => 'planned', 'price' => $price]);

        return $made;
    };
    $plan($this->f, TreatmentPlan::PROPOSED, 1500);
    $plan($this->f, TreatmentPlan::ACCEPTED, 4000);
    $plan($this->f, TreatmentPlan::DECLINED, 900);
    $plan($this->other, TreatmentPlan::PROPOSED, 7000);

    $waiting = ($this->props)('/clinic/treatment-plans');
    expect($waiting['counts'])->toMatchArray(['waiting' => 1, 'running' => 1, 'dropped' => 1])
        ->and($waiting['acceptance'])->toBe(['yes' => 1, 'answered' => 2])
        ->and($waiting['plans']['total'])->toBe(1)
        ->and($waiting['plans']['data'][0]['estimate'])->toEqual(1500);

    expect(($this->props)('/clinic/treatment-plans?view=running')['plans']['data'][0]['title'])->toBe('Plan accepted');
});

test('the X-ray list needs the plan feature and a clinical role', function () {
    $patient = $this->f->patient('Meera', 'Joshi');
    $file = fn (ReceptionFixture $fixture, int $patientId, string $type, array $teeth) => AttachedDocument::withoutGlobalScopes()->create([
        'clinic_id' => $fixture->clinic->id, 'patient_id' => $patientId, 'uploaded_by' => $fixture->owner->id, 'file_name' => "{$type}.jpg",
        'file_path' => "x/{$type}.jpg", 'file_size_bytes' => 10, 'document_type' => $type, 'scan_status' => AttachedDocument::SCAN_CLEAN, 'tooth_numbers' => $teeth,
    ]);
    $file($this->f, $patient->id, 'xray', [36]);
    $file($this->f, $patient->id, 'intraoral_photo', [11]);
    $file($this->f, $patient->id, 'id_proof', []);
    $file($this->other, $this->other->patient()->id, 'xray', [36]);

    ($this->asOwner)()->get('/clinic/imaging')->assertForbidden();
    ($this->subscribe)($this->f, ['patients', 'appointments', 'billing', 'xray']);

    $all = ($this->props)('/clinic/imaging');
    expect($all['counts'])->toBe(['all' => 2, 'xray' => 1, 'intraoral_photo' => 1, 'before_photo' => 0, 'after_photo' => 0])
        ->and($all['files']['total'])->toBe(2);
    expect(($this->props)('/clinic/imaging?tooth=36')['files']['data'][0]['name'])->toBe('xray.jpg');

    ($this->asRole)(ClinicRole::Receptionist)->get('/clinic/imaging')->assertForbidden();
});

test('money due is split by how old the bill is and leaves out paid bills', function () {
    $bill = fn (ReceptionFixture $fixture, string $first, float $price) => app(BillingService::class)
        ->createBill($fixture->clinic, $fixture->patient($first, 'Rao'), $fixture->branch, [['description' => 'Visit', 'quantity' => 1, 'unit_price' => $price]]);
    $age = fn ($made, int $days) => $made->forceFill(['issued_at' => now()->subDays($days)])->save();

    $age($bill($this->f, 'Recent', 500), 30);
    $age($bill($this->f, 'Month', 700), 31);
    $age($bill($this->f, 'Old', 900), 120);
    app(PaymentService::class)->recordPayment($bill($this->f, 'Paid', 300)->fresh(), PaymentMethod::Cash, 300);
    $bill($this->other, 'Elsewhere', 9999);

    $all = ($this->props)('/clinic/billing/outstanding');
    expect($all['total'])->toEqual(2100)
        ->and(collect($all['bands'])->map(fn (array $band) => (int) $band['amount'])->all())->toBe(['d0' => 500, 'd31' => 700, 'd61' => 0, 'd90' => 900])
        ->and(collect($all['patients']['data'])->pluck('name')->all())->toBe(['Old Rao', 'Month Rao', 'Recent Rao']);

    expect(($this->props)('/clinic/billing/outstanding?age=d90')['patients']['data'][0]['oldest_days'])->toBe(120);

    ($this->asRole)(ClinicRole::Doctor)->get('/clinic/billing/outstanding')->assertForbidden();
});

test('only the owner reads the activity log, and only their own clinic’s entries', function () {
    $audit = app(SecurityAudit::class);
    $audit->record('billing.refund_recorded', null, ['reason' => 'Charged twice'], ['clinic_id' => $this->f->clinic->id, 'actor_user_id' => $this->f->owner->id]);
    $audit->record('staff.suspended', null, [], ['clinic_id' => $this->f->clinic->id, 'actor_user_id' => $this->f->owner->id]);
    $audit->record('billing.refund_recorded', null, ['reason' => 'Not ours'], ['clinic_id' => $this->other->clinic->id]);

    $money = ($this->props)('/clinic/activity?area=money');
    expect($money['entries']['total'])->toBe(1)
        ->and($money['entries']['data'][0])->toMatchArray(['what' => 'Billing: refund recorded', 'reason' => 'Charged twice', 'who' => $this->f->owner->name]);

    ($this->asRole)(ClinicRole::ClinicAdmin)->get('/clinic/activity')->assertForbidden();
});

test('the owner sees the plan and how much of it is used', function () {
    ($this->subscribe)($this->f, ['patients', 'appointments', 'billing']);

    $page = ($this->props)('/clinic/subscription');
    expect($page['plan']['name'])->toBe('Dental Standard')
        ->and(collect($page['usage'])->firstWhere('label', 'Branches')['used'])->toBe(1);

    ($this->asRole)(ClinicRole::Receptionist)->get('/clinic/subscription')->assertForbidden();
});
