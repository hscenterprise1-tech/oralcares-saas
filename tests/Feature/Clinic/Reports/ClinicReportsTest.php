<?php

use App\BranchStatus;
use App\ClinicMembershipStatus;
use App\ClinicRole;
use App\LabCaseStatus;
use App\Models\Branch;
use App\Models\ClinicalEncounter;
use App\Models\ClinicExpense;
use App\Models\ClinicMembership;
use App\Models\ClinicReportExport;
use App\Models\ClinicSalaryStructure;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\DailyCashClosing;
use App\Models\LabOrder;
use App\Models\PatientVisit;
use App\Models\User;
use App\PaymentMethod;
use App\Services\BillingService;
use App\Services\Business\ClinicExpenses;
use App\Services\Business\ClinicPayroll;
use App\Services\ClinicContext;
use App\Services\PaymentService;
use App\Services\Physio\SessionPackages;
use App\Services\Reports\ClinicReports;
use App\Services\Staff\ClinicCustomAccess;
use App\Services\Treatment\PatientTreatments;
use App\UserType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;
use Tests\Support\TreatmentFixture;

/**
 * Reports: every report builds from the clinic's own records, filtered on
 * the server; specialty reports exist only where the clinic has that
 * specialty; money, payroll and expense reports need their permission; an
 * export is queued and only its owner downloads it.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00', 'Asia/Kolkata'));
    Storage::fake('private');
    $this->t = TreatmentFixture::make();
    $this->f = $this->t->f;
    giveAdminMoney($this->f->clinic, $this->f->owner);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $this->accountant = function (): array {
        $user = User::factory()->create(['user_type' => UserType::ClinicUser]);
        $membership = ClinicMembership::factory()->create([
            'clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'is_primary_owner' => false,
            'has_all_branches_access' => true, 'status' => ClinicMembershipStatus::Active,
        ]);
        $access = app(ClinicCustomAccess::class);
        $access->assign($membership, [$access->create($this->f->clinic, 'Accounts', 'Accountant', $this->f->owner)->id], $this->f->owner);

        return [$user, [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $this->f->branch->id]];
    };
    $this->t->actAsOwner();
    $this->report = function (string $key, array $query = [], ?callable $as = null): array {
        $result = null;
        ($as ?? $this->asOwner)()->get('/clinic/reports?'.http_build_query(['report' => $key, 'from' => '2026-10-01', 'to' => '2026-10-31', ...$query]))->assertOk()
            // The report comes with the page: no deferred load.
            ->assertInertia(function (Assert $page) use (&$result) {
                $result = $page->toArray()['props']['result'];
            });

        return $result;
    };
});

test('every report builds for a dental and physiotherapy clinic', function () {
    $keys = array_keys(app(ClinicReports::class)->available($this->f->clinic, $this->f->owner));

    expect($keys)->toContain('dental_procedures', 'physio_packages', 'finance_revenue', 'staff_payroll', 'expenses', 'whatsapp');
    foreach ($keys as $key) {
        $result = ($this->report)($key);
        expect($result)->toHaveKeys(['summary', 'columns', 'rows', 'truncated']);
    }
});

test('revenue, collection by method and refunds come from the clinic\'s bills and payments', function () {
    $patient = $this->f->patient('Rev', 'Enue');
    $bill = app(BillingService::class)->createBill($this->f->clinic, $patient, $this->f->branch, [['description' => 'Consultation', 'quantity' => 1, 'unit_price' => 1000]]);
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Upi, 600);

    $result = ($this->report)('finance_revenue');
    $summary = collect($result['summary'])->pluck('value', 'label');
    expect($summary['Billed'])->toEqual(1000)->and($summary['Collected'])->toEqual(600)
        ->and($result['rows'])->toEqual([['method' => 'Upi', 'payments' => 1, 'amount' => 600.0]]);

    $outstanding = ($this->report)('finance_outstanding');
    expect(collect($outstanding['summary'])->pluck('value', 'label')['Outstanding'])->toEqual(400);
});

test('package figures come from the package ledger', function () {
    $patient = $this->f->patient('Pack', 'Age');
    $treatment = app(PatientTreatments::class)->startAdHoc($patient, 'physiotherapy', 'Knee', $this->t->physio, $this->f->branch, $this->f->owner);
    app(SessionPackages::class)->sell($treatment, $this->f->branch, ['name' => 'Knee 10', 'sessions_total' => 10], $this->t->physio);

    $summary = collect(($this->report)('physio_packages')['summary'])->pluck('value', 'label');
    expect($summary['Packages sold'])->toBe(1)->and($summary['Sessions sold'])->toBe(10)->and($summary['Sessions left on active packages'])->toBe(10);
});

test('a dental clinic has no physiotherapy reports, even by address', function () {
    $plan = CompanyPlan::factory()->create();
    $plan->features()->sync(collect(['patients', 'billing', 'appointments', 'dental'])->map(fn ($k) => (CompanyFeature::where('key', $k)->first() ?? CompanyFeature::factory()->create(['key' => $k]))->id));
    CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'company_plan_id' => $plan->id]);

    ($this->asOwner)()->get('/clinic/reports')->assertInertia(fn (Assert $page) => $page
        ->where('reports', fn ($reports) => collect($reports)->pluck('key')->contains('dental_procedures') && collect($reports)->pluck('key')->doesntContain('physio_packages')));
    ($this->asOwner)()->get('/clinic/reports?report=physio_packages')->assertNotFound();
});

test('the clinic\'s reports are refused to the front desk and to a doctor with no practitioner profile', function (ClinicRole $role) {
    [$user, $session] = $this->f->memberWithRole($role);

    $this->actingAs($user)->withSession($session)->get('/clinic/reports')->assertForbidden();
})->with([ClinicRole::Receptionist, ClinicRole::Doctor]);

test('billing staff read and export the day-to-day money reports only', function () {
    [$user, $session] = $this->f->memberWithRole(ClinicRole::BillingStaff);
    $as = fn () => $this->actingAs($user)->withSession($session);

    $as()->get('/clinic/reports')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('reports', fn ($reports) => collect($reports)->pluck('key')->all() === ['finance_revenue', 'finance_outstanding', 'finance_items'])
        ->where('clinic.navigation', fn ($items) => collect($items)->firstWhere('key', 'reports')['sidebar_group'] === 'manage'));
    $as()->get('/clinic/reports/file?report=finance_revenue')->assertOk();
    // Nothing about patients, staff or the business as a whole, even by address.
    foreach (['patients_list', 'staff_workload', 'finance_by_doctor', 'finance_profit', 'expenses'] as $report) {
        $as()->get("/clinic/reports?report={$report}")->assertNotFound();
        $as()->get("/clinic/reports/file?report={$report}")->assertNotFound();
    }
});

test('the day closings report shows each counted day with its difference and reason, to the accountant', function () {
    [$user, $session] = ($this->accountant)();
    DailyCashClosing::create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'business_date' => now()->toDateString(), 'methods' => [], 'payments_count' => 2,
        'opening_cash' => 0, 'expected_cash' => 500, 'counted_cash' => 450, 'difference' => -50, 'notes' => 'Change given from the drawer', 'closed_at' => now(),
    ]);

    // Another clinic's closing on the same day is never part of this one's report.
    $other = ReceptionFixture::make('reports-other-clinic');
    DailyCashClosing::create([
        'clinic_id' => $other->clinic->id, 'branch_id' => $other->branch->id, 'business_date' => now()->toDateString(), 'methods' => [], 'payments_count' => 9,
        'opening_cash' => 0, 'expected_cash' => 9000, 'counted_cash' => 9000, 'difference' => 0, 'closed_at' => now(),
    ]);

    $this->actingAs($user)->withSession($session)->get('/clinic/reports?report=finance_closings')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('result.rows', fn ($rows) => collect($rows)->map(fn ($row) => [(float) $row['counted'], (float) $row['difference'], $row['note']])->all() === [[450.0, -50.0, 'Change given from the drawer']])
        ->where('result.summary.1.value', 1));
});

test('an accountant reads every money report and the financial summary, and no other kind', function () {
    [$user, $session] = ($this->accountant)();
    $as = fn () => $this->actingAs($user)->withSession($session);

    $as()->get('/clinic/reports')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('reports', fn ($reports) => collect($reports)->pluck('group')->unique()->values()->all() === ['Money']
            && collect(['finance_by_doctor', 'finance_profit', 'expenses', 'staff_payroll'])->diff(collect($reports)->pluck('key'))->isEmpty())
        ->where('clinic.navigation', fn ($items) => collect($items)->where('sidebar_group', 'manage')->pluck('key')->sort()->values()->all() === ['expenses', 'payroll', 'reports']));
    $as()->get('/clinic/billing/summary')->assertOk();
    $as()->get('/clinic/reports?report=patients_list')->assertNotFound();
});

test('an export is queued, written privately, guarded against spreadsheet formulas, and only its owner downloads it', function () {
    $this->f->patient('=HYPERLINK("x")', 'Evil');

    ($this->asOwner)()->post('/clinic/reports/exports', ['report' => 'patients_list', 'from' => '2026-10-01', 'to' => '2026-10-31'])->assertSessionHasNoErrors();
    $export = ClinicReportExport::query()->withoutGlobalScopes()->sole();

    expect($export->status)->toBe('ready')->and($export->rows)->toBe(1);
    expect(Storage::disk('private')->get($export->path))->toContain("'=HYPERLINK");
    ($this->asOwner)()->get("/clinic/reports/exports/{$export->id}")->assertOk();

    [$admin, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    $this->actingAs($admin)->withSession($session)->get("/clinic/reports/exports/{$export->id}")->assertNotFound();
});

test('a doctor gets their own reports only: their consultations and treatments, never anyone else\'s, whatever is asked', function () {
    [$doctorUser, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $me = $this->f->doctor('Dr. Mine', $doctorUser);
    $patient = $this->f->patient('Report', 'Patient');
    $signed = fn ($doctor) => ClinicalEncounter::query()->withoutGlobalScopes()->forceCreate([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
        'encounter_number' => 'ENC-'.fake()->unique()->numerify('######'), 'status' => 'completed', 'started_at' => now()->subDays(2), 'finalized_at' => now()->subDays(2), 'chief_complaint' => 'Pain',
    ]);
    $signed($me);
    $signed($this->f->doctorA);
    $asDoctor = fn () => $this->actingAs($doctorUser)->withSession($session);

    $asDoctor()->get('/clinic/reports')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('scope', 'mine')
        ->where('reports', fn ($reports) => collect($reports)->pluck('key')->contains('clinical_consultations')
            && collect($reports)->pluck('key')->doesntContain('finance_revenue')
            && collect($reports)->pluck('key')->doesntContain('staff_workload')
            && collect($reports)->every(fn ($report) => ! in_array('practitioner', $report['filters'], true))));

    // Asking for another practitioner still returns only their own.
    $rows = ($this->report)('clinical_consultations', ['practitioner_id' => $this->f->doctorA->id], $asDoctor)['rows'];
    expect($rows)->toHaveCount(1)->and($rows[0]['practitioner'])->toBe('Dr. Mine');
    $asDoctor()->get('/clinic/reports?report=finance_revenue')->assertNotFound();

    // The owner sees both, and may choose the practitioner.
    expect(($this->report)('clinical_consultations')['rows'])->toHaveCount(2)
        ->and(($this->report)('clinical_consultations', ['practitioner_id' => $this->f->doctorA->id])['rows'])->toHaveCount(1);
});

test('the lab work report lists the period\'s cases with the late ones counted, and a doctor reads only their own', function () {
    $this->f->clinic->update(['specialties' => ['dental']]);
    [$doctorUser, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $me = $this->f->doctor('Dr. Mine', $doctorUser);
    $patient = $this->f->patient('Lab', 'Patient');
    $case = fn ($doctor, array $extra = []) => LabOrder::query()->withoutGlobalScopes()->forceCreate([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $patient->id, 'requesting_doctor_id' => $doctor->id,
        'lab_order_number' => 'LAB-'.fake()->unique()->numerify('######'), 'status' => LabCaseStatus::Requested, 'restoration' => 'Zirconia crown',
        'requested_teeth' => [26], 'delivery_due_date' => '2026-10-10', ...$extra,
    ]);
    $case($me);
    $case($this->f->doctorA, ['status' => LabCaseStatus::Fitted]);

    $mine = ($this->report)('dental_lab', ['practitioner_id' => $this->f->doctorA->id], fn () => $this->actingAs($doctorUser)->withSession($session));
    $all = ($this->report)('dental_lab');

    expect(array_column($mine['summary'], 'value', 'label'))->toMatchArray(['Ordered' => 1, 'Still pending' => 1, 'Late' => 1, 'Fitted or completed' => 0])
        ->and($mine['rows'])->toHaveCount(1)
        ->and($mine['rows'][0])->toMatchArray(['patient' => 'Lab Patient', 'work' => 'Zirconia crown', 'teeth' => '26', 'doctor' => 'Dr. Mine', 'due' => '2026-10-10'])
        ->and($all['rows'])->toHaveCount(2);
});

test('the treatments report lists each treatment started, with its status and sessions', function () {
    $patient = $this->f->patient('Treat', 'Ment');
    app(PatientTreatments::class)->startAdHoc($patient, 'physiotherapy', 'Knee rehab', $this->t->physio, $this->f->branch, $this->f->owner, ['sessions_planned' => 8]);

    $result = ($this->report)('clinical_treatments');
    expect(collect($result['summary'])->pluck('value', 'label')['Treatments started'])->toBe(1)
        ->and($result['rows'][0])->toMatchArray(['treatment' => 'Knee rehab', 'status' => 'In progress', 'sessions_done' => 0, 'sessions_planned' => 8]);
});

test('the patients report shows each patient\'s whole picture and narrows by new or repeat, treatment and payment', function () {
    $visit = fn ($patient, string $date) => PatientVisit::query()->withoutGlobalScopes()->forceCreate([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $patient->id, 'doctor_id' => $this->f->doctorA->id,
        'visit_date' => $date, 'visit_status' => 'completed', 'registration_type' => 'new',
    ]);
    $newcomer = $this->f->patient('New', 'Comer');
    $visit($newcomer, '2026-10-15');
    $regular = $this->f->patient('Old', 'Regular');
    $visit($regular, '2026-08-01');
    $visit($regular, '2026-10-16');
    app(PatientTreatments::class)->startAdHoc($regular, 'physiotherapy', 'Knee rehab', $this->t->physio, $this->f->branch, $this->f->owner);
    $bill = app(BillingService::class)->createBill($this->f->clinic, $regular, $this->f->branch, [['description' => 'Session', 'quantity' => 1, 'unit_price' => 1000]]);
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Upi, 400);

    $names = fn (array $query = []) => collect(($this->report)('patients_list', $query)['rows'])->pluck('patient')->sort()->values()->all();
    $rows = collect(($this->report)('patients_list')['rows'])->keyBy('patient');

    expect($rows['Old Regular'])->toMatchArray(['type' => 'Repeat', 'visits' => 1, 'treatments' => 'Knee rehab', 'treatment_state' => '1 under way', 'billed' => 1000.0, 'paid' => 400.0, 'owed' => 600.0])
        ->and($rows['New Comer']['type'])->toBe('New')
        ->and($names(['patient_type' => 'new']))->toContain('New Comer')->not->toContain('Old Regular')
        ->and($names(['patient_type' => 'repeat']))->toBe(['Old Regular'])
        ->and($names(['treatment_name' => 'Knee rehab']))->toBe(['Old Regular'])
        ->and($names(['treatment' => 'none']))->not->toContain('Old Regular')
        ->and($names(['payment' => 'balance']))->toBe(['Old Regular'])
        // A value the report does not offer is ignored, not trusted.
        ->and($names(['payment' => 'anything']))->toContain('Old Regular', 'New Comer');
});

test('what was billed lists every bill line with its treatment and the share of its bill paid', function () {
    $patient = $this->f->patient('Line', 'Items');
    $treatment = app(PatientTreatments::class)->startAdHoc($patient, 'physiotherapy', 'Back rehab', $this->t->physio, $this->f->branch, $this->f->owner);
    $bill = app(BillingService::class)->createBill($this->f->clinic, $patient, $this->f->branch, [['description' => 'Session', 'quantity' => 1, 'unit_price' => 800, 'patient_treatment_id' => $treatment->id]]);
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Cash, 400);

    $result = ($this->report)('finance_items');
    expect($result['rows'][0])->toMatchArray(['patient' => 'Line Items', 'item' => 'Session', 'amount' => 800.0, 'paid' => 400.0])
        ->and(collect($result['summary'])->pluck('value', 'label')['Balance'])->toEqual(400);
});

test('revenue by doctor groups the billed lines by the doctor they were billed under, with paid and balance', function () {
    $patient = $this->f->patient('Doc', 'Wise');
    $bill = app(BillingService::class)->createBill($this->f->clinic, $patient, $this->f->branch, [
        ['description' => 'Root canal', 'quantity' => 1, 'unit_price' => 6000],
        ['description' => 'Filling', 'quantity' => 1, 'unit_price' => 2000],
    ], doctor: $this->t->physio);
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Cash, 4000);

    $result = ($this->report)('finance_by_doctor');
    $row = collect($result['rows'])->firstWhere('doctor', $this->t->physio->name);

    expect($row)->toMatchArray(['lines' => 2, 'patients' => 1, 'billed' => 8000.0, 'paid' => 4000.0, 'balance' => 4000.0])
        ->and(collect($result['summary'])->pluck('value', 'label')['Billed'])->toEqual(8000);
});

test('revenue by service groups the billed lines by what they were for, most revenue first', function () {
    $patient = $this->f->patient('Service', 'Wise');
    $bill = app(BillingService::class)->createBill($this->f->clinic, $patient, $this->f->branch, [
        ['description' => 'Root canal', 'quantity' => 1, 'unit_price' => 6000],
        ['description' => 'Filling', 'quantity' => 2, 'unit_price' => 1000],
    ]);
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Upi, 8000);

    $rows = collect(($this->report)('finance_by_service')['rows']);

    expect($rows->pluck('service')->first())->toBe('Root canal')
        ->and($rows->firstWhere('service', 'Filling'))->toMatchArray(['quantity' => 2, 'billed' => 2000.0, 'paid' => 2000.0, 'balance' => 0.0]);
});

test('the two revenue reports need the billing permission', function () {
    [$doctor, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->f->doctor('Dr. Reports', $doctor);
    $keys = [];
    $this->actingAs($doctor)->withSession($session)->get('/clinic/reports')->assertOk()->assertInertia(function (Assert $page) use (&$keys) {
        $keys = collect($page->toArray()['props']['reports'])->pluck('key')->all();
    });

    expect($keys)->not->toContain('finance_by_doctor')->and($keys)->not->toContain('finance_by_service')->and($keys)->not->toContain('finance_items');
});

test('a member limited to one branch reads only that branch\'s figures, whatever branch they ask for', function () {
    $other = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Second Branch', 'status' => BranchStatus::Active]);
    $patient = $this->f->patient('Branch', 'Wise');
    $billing = app(BillingService::class);
    $billing->createBill($this->f->clinic, $patient, $this->f->branch, [['description' => 'Main branch filling', 'quantity' => 1, 'unit_price' => 1000]]);
    $billing->createBill($this->f->clinic, $patient, $other, [['description' => 'Second branch crown', 'quantity' => 1, 'unit_price' => 5000]]);

    [$member, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    $membership = ClinicMembership::query()->where('user_id', $member->id)->firstOrFail();
    $membership->forceFill(['has_all_branches_access' => false])->save();
    $membership->syncAssignedBranches(collect([$this->f->branch]));
    $as = fn () => $this->actingAs($member)->withSession($session);

    $services = fn (array $query) => collect(($this->report)('finance_by_service', $query, $as)['rows'])->pluck('service')->all();

    // No branch asked, the other branch asked: both read the member's own branch only.
    expect($services([]))->toBe(['Main branch filling'])
        ->and($services(['branch_id' => $other->id]))->toBe(['Main branch filling']);

    // They are offered only their own branch to choose from.
    $as()->get('/clinic/reports?report=finance_by_service')->assertInertia(fn (Assert $page) => $page->has('options.branches', 1)->where('options.branches.0.id', $this->f->branch->id));

    // The owner still sees the whole clinic.
    expect(collect(($this->report)('finance_by_service')['rows'])->pluck('service')->all())->toContain('Main branch filling', 'Second branch crown');
});

test('the patients report names the doctor who saw the patient and shows what was refunded', function () {
    $patient = $this->f->patient('Seen', 'Refunded');
    PatientVisit::query()->withoutGlobalScopes()->forceCreate([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $patient->id, 'doctor_id' => $this->f->doctorB->id,
        'visit_date' => '2026-10-15', 'visit_status' => 'completed', 'registration_type' => 'new',
    ]);
    $bill = app(BillingService::class)->createBill($this->f->clinic, $patient, $this->f->branch, [['description' => 'Filling', 'quantity' => 1, 'unit_price' => 1000]]);
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Upi, 1000);
    app(PaymentService::class)->recordRefund($bill->fresh(), 300, 'Not done');

    $result = ($this->report)('patients_list');
    $summary = collect($result['summary'])->pluck('value', 'label');

    expect(collect($result['rows'])->keyBy('patient')['Seen Refunded'])->toMatchArray(['doctor' => $this->f->doctorB->name, 'billed' => 1000.0, 'paid' => 1000.0, 'refunded' => 300.0])
        ->and($summary['Collected'])->toEqual(1000)
        ->and($summary['Refunded'])->toEqual(300);
});

test('new patients are counted by how they heard about the clinic, with what each group has paid less refunds', function () {
    $friend = $this->f->patient('Asha', 'Friend');
    $friend->profile()->updateOrCreate([], ['clinic_id' => $friend->clinic_id, 'referral_source' => 'friend_family']);
    $this->f->patient('Neel', 'Unasked');
    $bill = app(BillingService::class)->createBill($this->f->clinic, $friend, $this->f->branch, [['description' => 'Filling', 'quantity' => 1, 'unit_price' => 1000]]);
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Upi, 800);
    app(PaymentService::class)->recordRefund($bill->fresh(), 100, 'Overcharged');

    $result = ($this->report)('patients_sources');

    expect($result['rows'])->toEqual([
        ['source' => 'Friend or family', 'patients' => 1, 'collected' => 700],
        ['source' => 'Not asked', 'patients' => 1, 'collected' => 0],
    ])->and(collect($result['summary'])->pluck('value', 'label')->all())->toEqual(['New patients' => 2, 'Told us how' => 1, 'Collected from them' => 700]);
});

test('profit and loss takes refunds, approved expenses and salaries off the money collected, month by month', function () {
    $bill = app(BillingService::class)->createBill($this->f->clinic, $this->f->patient('Profit', 'Loss'), $this->f->branch, [['description' => 'Implant', 'quantity' => 1, 'unit_price' => 50000]]);
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Upi, 50000);
    app(PaymentService::class)->recordRefund($bill->fresh(), 1000, 'Overcharged');
    $category = app(ClinicExpenses::class)->categories($this->f->clinic)->first();
    // A request nobody has approved is not money spent.
    foreach (['paid' => 4000, 'pending' => 9000] as $status => $amount) {
        ClinicExpense::query()->withoutGlobalScopes()->create([
            'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'category_id' => $category->id,
            'title' => 'Supplies', 'amount' => $amount, 'spent_on' => '2026-10-05', 'status' => $status, 'created_by' => $this->f->owner->id,
        ]);
    }
    ClinicSalaryStructure::query()->withoutGlobalScopes()->create([
        'clinic_id' => $this->f->clinic->id, 'clinic_employee_id' => $this->f->doctorA->id, 'salary_type' => 'monthly', 'base_amount' => 20000, 'effective_from' => '2026-01-01', 'created_by' => $this->f->owner->id,
    ]);
    app(ClinicPayroll::class)->open($this->f->clinic, '2026-10', $this->f->owner);

    $result = ($this->report)('finance_profit', ['from' => '2026-09-15', 'to' => '2026-10-20']);

    expect($result['rows'])->toEqual([
        ['month' => 'September 2026', 'collected' => 0, 'expenses' => 0, 'salaries' => 0, 'profit' => 0, 'payroll' => 'Not worked out yet'],
        ['month' => 'October 2026', 'collected' => 49000, 'expenses' => 4000, 'salaries' => 20000, 'profit' => 25000, 'payroll' => 'Draft, not finalised'],
    ])
        // September's salaries are missing, so the total is not called profit.
        ->and(collect($result['summary'])->pluck('value', 'label')['Left before salaries are worked out'])->toEqual(25000)
        ->and(collect(($this->report)('finance_profit')['summary'])->pluck('value', 'label')['Profit'])->toEqual(25000);
});

test('profit and loss is the whole clinic\'s, so a member limited to one branch does not get it', function () {
    [$admin, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    $as = fn () => $this->actingAs($admin)->withSession($session);
    $as()->get('/clinic/reports?report=finance_profit')->assertOk();

    $membership = ClinicMembership::query()->where('user_id', $admin->id)->firstOrFail();
    $membership->forceFill(['has_all_branches_access' => false])->save();
    $membership->syncAssignedBranches(collect([$this->f->branch]));

    $as()->get('/clinic/reports?report=finance_profit')->assertNotFound();
});

test('treatments stopped midway are those whose patient has not come for a month and has nothing booked', function () {
    $this->travelTo(CarbonImmutable::parse('2026-08-01 10:00', 'Asia/Kolkata'));
    $start = function (string $name) {
        $patient = $this->f->patient($name, 'Patient');
        app(PatientTreatments::class)->startAdHoc($patient, 'physiotherapy', "{$name} plan", $this->t->physio, $this->f->branch, $this->f->owner);

        return $patient;
    };
    $start('Gone');
    $seen = $start('Seen');
    $booked = $start('Booked');
    $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00', 'Asia/Kolkata'));
    PatientVisit::query()->withoutGlobalScopes()->forceCreate([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $seen->id, 'doctor_id' => $this->f->doctorA->id,
        'visit_date' => '2026-10-10', 'visit_status' => 'completed', 'registration_type' => 'repeat',
    ]);
    $this->f->appointment($booked, $this->f->doctorA, CarbonImmutable::parse('2026-10-25 10:00'));

    $result = ($this->report)('clinical_dropoffs');

    expect($result['rows'])->toHaveCount(1)
        ->and($result['rows'][0])->toMatchArray(['patient' => 'Gone Patient', 'treatment' => 'Gone plan', 'last_visit' => null, 'days' => 80]);
});

test('the patients report counts only the chosen branch\'s money for a patient seen at two branches', function () {
    $other = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Second Branch', 'status' => BranchStatus::Active]);
    $patient = $this->f->patient('Both', 'Branches');
    foreach ([[$this->f->branch, 1000], [$other, 5000]] as [$branch, $price]) {
        PatientVisit::query()->withoutGlobalScopes()->forceCreate([
            'clinic_id' => $this->f->clinic->id, 'branch_id' => $branch->id, 'patient_id' => $patient->id, 'doctor_id' => $this->f->doctorA->id,
            'visit_date' => '2026-10-15', 'visit_status' => 'completed', 'registration_type' => 'new',
        ]);
        $bill = app(BillingService::class)->createBill($this->f->clinic, $patient, $branch, [['description' => 'Work', 'quantity' => 1, 'unit_price' => $price]]);
        app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Upi, $price / 2);
    }

    $result = ($this->report)('patients_list', ['branch_id' => $this->f->branch->id]);
    $summary = collect($result['summary'])->pluck('value', 'label');

    expect($result['rows'][0])->toMatchArray(['billed' => 1000.0, 'paid' => 500.0, 'owed' => 500.0])
        ->and($summary['Billed'])->toEqual(1000)
        ->and($summary['Collected'])->toEqual(500)
        ->and($summary['Still owed'])->toEqual(500);
});

test('the branch comparison puts every branch\'s billed, paid and share side by side, and is not offered to a member limited to one branch', function () {
    $other = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Second Branch', 'status' => BranchStatus::Active]);
    $patient = $this->f->patient('Compare', 'Wise');
    $billing = app(BillingService::class);
    $billing->createBill($this->f->clinic, $patient, $this->f->branch, [['description' => 'Filling', 'quantity' => 1, 'unit_price' => 1000]]);
    $bill = $billing->createBill($this->f->clinic, $patient, $other, [['description' => 'Crown', 'quantity' => 1, 'unit_price' => 3000]]);
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Cash, 1000);

    $result = ($this->report)('finance_by_branch');
    $rows = collect($result['rows'])->keyBy('branch');

    expect($rows[$other->name])->toMatchArray(['bills' => 1, 'billed' => 3000.0, 'paid' => 1000.0, 'balance' => 2000.0, 'share' => 75.0])
        ->and($rows[$this->f->branch->name])->toMatchArray(['billed' => 1000.0, 'paid' => 0.0, 'share' => 25.0])
        ->and(collect($result['rows'])->pluck('branch')->first())->toBe($other->name);

    [$member, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    $membership = ClinicMembership::query()->where('user_id', $member->id)->firstOrFail();
    $membership->forceFill(['has_all_branches_access' => false])->save();
    $membership->syncAssignedBranches(collect([$this->f->branch]));

    $keys = [];
    $this->actingAs($member)->withSession($session)->get('/clinic/reports')->assertOk()->assertInertia(function (Assert $page) use (&$keys) {
        $keys = collect($page->toArray()['props']['reports'])->pluck('key')->all();
    });
    expect($keys)->not->toContain('finance_by_branch');
});
