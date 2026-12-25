<?php

use App\ClinicMembershipStatus;
use App\ClinicRole;
use App\Models\ClinicEmployee;
use App\Models\ClinicMembership;
use App\Models\PatientAlert;
use App\Models\User;
use App\Services\BillingService;
use App\Services\Clinical\EncounterWorkspace;
use App\Services\ClinicContext;
use App\Services\Patient\Patient360\Patient360SectionPolicy;
use App\Services\Patient\PatientClinicalEntries;
use App\Services\Reception\ReceptionCheckIn;
use App\Services\Staff\ClinicCustomAccess;
use App\Services\Treatment\PatientTreatments;
use App\UserType;
use Carbon\CarbonImmutable;
use Illuminate\View\View;
use Tests\Support\TreatmentFixture;

/*
 * Billing and accounts read what money needs: who the patient is, what was
 * charged and what is paid. No allergy, alert, medical history, complaint,
 * diagnosis, medicine or clinical note reaches them by any route.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $t = TreatmentFixture::make('billing-privacy');
    $this->f = $t->f;
    $this->patient = $this->f->patient('Ravi', 'Kumar', ['current_practitioner_id' => $this->f->doctorA->id]);
    $t->actAsOwner();

    $entries = app(PatientClinicalEntries::class);
    foreach (['allergy' => 'Qzallergy', 'condition' => 'Qzcondition', 'medication' => 'Qzhomemedicine'] as $kind => $label) {
        $entries->add($this->patient, $kind, $entries->prepare($this->f->clinic->id, $kind, [['label' => $label]], 'x'), 'registration', null);
    }
    PatientAlert::query()->create(['patient_id' => $this->patient->id, 'clinic_id' => $this->f->clinic->id, 'type' => 'flag', 'description' => 'Qzflag', 'severity' => 'critical']);
    $this->patient->medicalHistory()->updateOrCreate([], ['clinic_id' => $this->f->clinic->id, 'notes' => 'Qzhistorynote']);

    app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $this->patient, doctor: $this->f->doctorA);
    $workspace = app(EncounterWorkspace::class);
    $encounter = $workspace->startForPatient($this->patient, $this->f->branch, $this->f->doctorA);
    $workspace->autosave($encounter, ['chief_complaint' => 'Qzcomplaint', 'examination' => 'Qzexamination'], 0);
    $workspace->addDiagnosis($encounter, ['description' => 'Qzdiagnosis']);
    $workspace->finalize($encounter, $this->f->doctorA);
    app(PatientTreatments::class)->startAdHoc($this->patient, 'dental', 'Qztreatment', $this->f->doctorA, $this->f->branch, $this->f->owner);
    $this->bill = app(BillingService::class)->createBill($this->f->clinic, $this->patient, $this->f->branch, [['description' => 'Qzchargeline', 'quantity' => 1, 'unit_price' => 900]]);

    $this->as = function (array $member) {
        app()->forgetScopedInstances();
        foreach (app('router')->getRoutes() as $route) {
            $route->flushController();
        }

        return $this->actingAs($member[0]->fresh())->withSession($member[1]);
    };
    $this->member = function (string $job): array {
        if ($job === 'billing') {
            return $this->f->memberWithRole(ClinicRole::BillingStaff);
        }
        if ($job === 'reception') {
            return $this->f->memberWithRole(ClinicRole::Receptionist);
        }
        $user = User::factory()->create(['user_type' => UserType::ClinicUser]);
        $membership = ClinicMembership::factory()->create(['clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'has_all_branches_access' => true, 'status' => ClinicMembershipStatus::Active]);
        ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'name' => $job, 'email' => $user->email, 'status' => 'active']);
        $access = app(ClinicCustomAccess::class);
        $access->assign($membership, [$access->create($this->f->clinic, $job, $job, $this->f->owner)->id], $this->f->owner);

        return [$user, [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $this->f->branch->id]];
    };
    /** Every place this patient can be read, and what came back. */
    $this->read = function (array $member): array {
        $id = $this->patient->id;
        $urls = ["/clinic/patients/{$id}", "/clinic/patients/{$id}/print", "/clinic/patients/{$id}/treatments", '/clinic/patients', '/clinic/patients?view=all', '/clinic/patients/directory?view=all', '/clinic/treatments', '/clinic/search?q=Ravi', '/clinic/search/patients?q=Ravi', '/clinic/dashboard/patients?q=Ravi', '/clinic/billing', '/clinic/billing/outstanding', '/clinic/dashboard', "/clinic/billing/bills/{$this->bill->id}", "/clinic/billing/bills/{$this->bill->id}/print"];
        foreach (array_keys(Patient360SectionPolicy::SECTIONS) as $section) {
            $endpoint = ['clinical' => 'encounters', 'communication' => 'communications'][$section] ?? $section;
            $urls[] = "/clinic/patients/{$id}/360/{$endpoint}";
        }
        $seen = [];
        foreach ($urls as $url) {
            $response = ($this->as)($member)->get($url, ['Accept' => 'text/html, application/json']);
            $body = $response->getStatusCode() === 200 ? (string) $response->getContent() : '';
            $page = isset($response->baseResponse->original) && $response->baseResponse->original instanceof View ? ($response->baseResponse->original->getData()['page'] ?? null) : null;
            if ($page) {
                $body = json_encode($page['props']);
                $later = collect($page['deferredProps'] ?? [])->flatten()->implode(',');
                if ($later !== '') {
                    $body .= ($this->as)($member)->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) ($page['version'] ?? ''), 'X-Inertia-Partial-Component' => $page['component'], 'X-Inertia-Partial-Data' => $later])->getContent();
                }
            }
            foreach (['Qzallergy', 'Qzcondition', 'Qzhomemedicine', 'Qzflag', 'Qzhistorynote', 'Qzcomplaint', 'Qzexamination', 'Qzdiagnosis', 'Qztreatment', 'Qzchargeline'] as $marker) {
                if (stripos($body, $marker) !== false) {
                    $seen[$marker][] = str_replace("/{$id}", '/#', $url);
                }
            }
        }

        return $seen;
    };
});

const CLINICAL_MARKERS = ['Qzallergy', 'Qzcondition', 'Qzhomemedicine', 'Qzflag', 'Qzhistorynote', 'Qzcomplaint', 'Qzexamination', 'Qzdiagnosis'];

test('billing and accounts never receive clinical information', function (string $job) {
    $seen = ($this->read)(($this->member)($job));

    expect(array_intersect_key($seen, array_flip(CLINICAL_MARKERS)))->toBe([]);
})->with(['billing', 'Accountant']);

test('billing reads the charge and the treatment it is for; accounts read the charge alone', function () {
    expect(($this->read)(($this->member)('billing')))->toHaveKeys(['Qzchargeline', 'Qztreatment']);
    expect(($this->read)(($this->member)('Accountant')))->toHaveKey('Qzchargeline')->not->toHaveKey('Qztreatment');
});

test('the front desk still sees the safety flags it needs at check-in', function () {
    expect(($this->read)(($this->member)('reception')))->toHaveKeys(['Qzallergy', 'Qzflag'])
        ->not->toHaveKeys(['Qzdiagnosis', 'Qzcomplaint']);
});
