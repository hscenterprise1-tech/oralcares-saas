<?php

use App\ClinicRole;
use App\Models\Branch;
use App\Models\ClinicFeeVersion;
use App\Models\ClinicMembership;
use App\Models\PatientBilling;
use App\Models\PatientBillingItem;
use App\Models\PatientVisit;
use App\Models\TreatmentPlan;
use App\Services\Billing\ClinicFees;
use App\Services\Billing\VisitFees;
use App\Services\BillingService;
use App\Services\ClinicContext;
use App\Services\ClinicRoleAssignmentService;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\ReceptionFixture;

/*
 * Phase 1, Package 1: fee versions, the resolver and the server-side visit
 * classification (new / repeat / follow-up / emergency), with the owner's case
 * closure rule and the explicit zero-fee rule.
 */

beforeEach(function () {
    $this->f = ReceptionFixture::make();
    $this->clinic = $this->f->clinic;
    $this->branch = $this->f->branch;
    $this->other = Branch::factory()->create(['clinic_id' => $this->clinic->id]);
    $this->doctor = $this->f->doctor('Dr Fee');
    $this->patient = $this->f->patient('Rahul', 'Sharma');
    $this->fees = app(ClinicFees::class);
    $this->visits = app(VisitFees::class);
    $this->set = fn (string $key, float $amount, ?Branch $branch = null, $doctor = null, bool $enabled = true) => $this->fees->change($this->clinic, $this->f->owner, $key, $branch, $doctor, $amount, $enabled);
    $this->plan = fn (string $status, $patient = null) => TreatmentPlan::withoutGlobalScopes()->create(['clinic_id' => $this->clinic->id, 'patient_id' => ($patient ?? $this->patient)->id, 'title' => 'Plan', 'status' => $status]);
    $this->attend = fn ($patient = null, ?Branch $at = null) => PatientVisit::withoutGlobalScopes()->create([
        'clinic_id' => $this->clinic->id, 'branch_id' => ($at ?? $this->branch)->id, 'patient_id' => ($patient ?? $this->patient)->id,
        'visit_date' => now()->toDateString(), 'visit_status' => 'completed', 'queue_status' => 'completed',
    ]);
    $this->switchOn = fn () => $this->clinic->update(['billing_config' => [...($this->clinic->billing_config ?? []), 'fee_rules_enabled' => true]]);
    $this->quote = fn (array $args = []) => $this->visits->quote($this->clinic->fresh(), $this->args_branch ?? $this->branch, $args['patient'] ?? $this->patient, $args['doctor'] ?? $this->doctor, 'dental', $args['emergency'] ?? false, $args['plan'] ?? null);
});

test('the lookup goes doctor at branch, doctor, branch, clinic, and an explicit zero never falls through', function () {
    ($this->set)('consultation_new', 300);
    ($this->set)('consultation_new', 400, $this->branch);
    ($this->set)('consultation_new', 500, null, $this->doctor);
    $at = fn () => $this->fees->resolve($this->clinic->id, 'consultation_new', $this->branch->id, $this->doctor->id);

    expect((float) $at()->amount)->toBe(500.0);
    ($this->set)('consultation_new', 650, $this->branch, $this->doctor);
    expect((float) $at()->amount)->toBe(650.0);
    expect((float) $this->fees->resolve($this->clinic->id, 'consultation_new', $this->other->id, null)->amount)->toBe(300.0)
        ->and((float) $this->fees->resolve($this->clinic->id, 'consultation_new', $this->branch->id, null)->amount)->toBe(400.0);

    ($this->set)('consultation_new', 0, null, $this->doctor);
    ($this->set)('consultation_new', 0, $this->branch, $this->doctor);
    $free = $at();
    expect((float) $free->amount)->toBe(0.0)->and($free->is_enabled)->toBeTrue();
    expect($this->fees->resolve($this->clinic->id, 'consultation_repeat', $this->branch->id, $this->doctor->id))->toBeNull();
});

test('a changed fee closes the old version instead of editing it, and the change is audited', function () {
    $first = ($this->set)('consultation_new', 300);
    $this->travel(2)->days();
    $second = ($this->set)('consultation_new', 350);

    expect($first->fresh()->effective_to)->not->toBeNull()
        ->and((float) $first->fresh()->amount)->toBe(300.0)
        ->and($second->effective_to)->toBeNull();
    expect(DB::table('security_audit_logs')->where('event', 'fee.changed')->count())->toBe(2);
});

test('only the owner or an all-branch admin may change a fee, never a branch admin (through the page)', function () {
    $post = fn ($user, $session, float $amount = 111) => $this->actingAs($user)->withSession($session)->post(route('admin.settings.fees.store'), ['fee_key' => 'consultation_new', 'branch_id' => $this->branch->id, 'amount' => $amount, 'enabled' => true]);

    // The owner.
    $ownerSession = [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => ClinicMembership::withoutGlobalScopes()->where('user_id', $this->f->owner->id)->value('id'), ClinicContext::SESSION_BRANCH_ID => $this->branch->id];
    $post($this->f->owner, $ownerSession)->assertSessionHasNoErrors()->assertRedirect();
    expect((float) $this->fees->resolve($this->clinic->id, 'consultation_new', $this->branch->id, null)->amount)->toBe(111.0);

    // All-Branch Access with the settings permission at one branch of two: a fee for that branch is allowed, a clinic-wide fee is not. At both: allowed.
    [$admin, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    $this->actingAs($admin)->withSession($session)->post(route('admin.settings.fees.store'), ['fee_key' => 'consultation_new', 'amount' => 222, 'enabled' => true])->assertForbidden();
    app(ClinicRoleAssignmentService::class)->syncRoles($admin, [ClinicRole::ClinicAdmin->value], [$this->branch, $this->other]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $post($admin->fresh(), $session, 222)->assertSessionHasNoErrors()->assertRedirect();
    expect((float) $this->fees->resolve($this->clinic->id, 'consultation_new', $this->branch->id, null)->amount)->toBe(222.0);

    // A branch admin: no All-Branch Access, so not even their own branch's fee. Fees stay as they were.
    [$branchAdmin, $branchSession] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    ClinicMembership::withoutGlobalScopes()->whereKey($branchSession[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID])->update(['has_all_branches_access' => false]);
    $post($branchAdmin->fresh(), $branchSession, 333)->assertForbidden();
    $this->actingAs($branchAdmin->fresh())->withSession($branchSession)->put(route('admin.settings.fees.rules'), ['rules_enabled' => true])->assertForbidden();
    expect((float) $this->fees->resolve($this->clinic->id, 'consultation_new', $this->branch->id, null)->amount)->toBe(222.0);
    $this->actingAs($branchAdmin->fresh())->withSession($branchSession)->get(route('admin.settings.fees'))->assertForbidden();
});

test('the rules stay off, and price nothing, until the switch is on', function () {
    ($this->set)('consultation_new', 300);
    expect(($this->quote)())->toBeNull();
    ($this->switchOn)();
    expect(($this->quote)()['total'])->toBe(300.0);
});

test('physio visits are not touched even when the switch is on', function () {
    ($this->set)('consultation_new', 300);
    ($this->switchOn)();
    expect($this->visits->quote($this->clinic->fresh(), $this->branch, $this->patient, $this->doctor, 'physiotherapy'))->toBeNull();
});

test('classification: new, repeat and follow-up by the owner\'s case closure rule', function () {
    ($this->set)('consultation_new', 300);
    ($this->set)('consultation_repeat', 200);
    ($this->set)('consultation_follow_up', 100);
    ($this->switchOn)();
    $kind = fn (array $args = []) => ($this->quote)($args)['kind'];

    expect($kind())->toBe('consultation_new');
    ($this->attend)();
    expect($kind())->toBe('consultation_repeat');

    foreach (['proposed', 'presented', 'accepted', 'active', 'paused'] as $open) {
        $plan = ($this->plan)($open);
        expect($kind(['plan' => $plan->id]))->toBe('consultation_follow_up', "{$open} keeps the case open");
    }
    foreach (['completed', 'declined', 'cancelled', 'referred'] as $closed) {
        $plan = ($this->plan)($closed);
        expect($kind(['plan' => $plan->id]))->toBe('consultation_repeat', "{$closed} closes the case");
    }
});

test('with several plans open, the plan the desk names decides; a plan of another patient is ignored', function () {
    ($this->set)('consultation_repeat', 200);
    ($this->set)('consultation_follow_up', 100);
    ($this->switchOn)();
    ($this->attend)();
    $open = ($this->plan)('active');
    $closed = ($this->plan)('completed');
    $stranger = ($this->plan)('active', $this->f->patient('Other', 'Person'));

    expect(($this->quote)(['plan' => $open->id])['kind'])->toBe('consultation_follow_up')
        ->and(($this->quote)(['plan' => $closed->id])['kind'])->toBe('consultation_repeat')
        ->and(($this->quote)(['plan' => $stranger->id])['kind'])->toBe('consultation_repeat')
        ->and(($this->quote)([])['kind'])->toBe('consultation_repeat');
});

test('a visit at another branch makes the patient old, and its open case still gives a follow-up', function () {
    ($this->set)('consultation_new', 300);
    ($this->set)('consultation_follow_up', 100);
    ($this->switchOn)();
    ($this->attend)(null, $this->other);
    $plan = ($this->plan)('accepted');

    expect(($this->quote)(['plan' => $plan->id])['kind'])->toBe('consultation_follow_up')
        ->and(($this->quote)(['plan' => $plan->id])['total'])->toBe(100.0);
});

test('emergency replaces the normal fee when set, otherwise the normal fee applies', function () {
    ($this->set)('consultation_new', 300);
    ($this->switchOn)();
    expect(($this->quote)(['emergency' => true])['total'])->toBe(300.0);

    ($this->set)('consultation_emergency', 900);
    expect(($this->quote)(['emergency' => true]))->toMatchArray(['kind' => 'consultation_emergency', 'total' => 900.0]);

    ($this->set)('consultation_emergency', 900, null, null, false);
    expect(($this->quote)(['emergency' => true])['total'])->toBe(300.0);
});

test('a doctor with an explicit zero fee stays free while others inherit the clinic fee', function () {
    ($this->set)('consultation_new', 300);
    $free = $this->f->doctor('Dr Free');
    ($this->set)('consultation_new', 0, null, $free);
    ($this->switchOn)();

    expect(($this->quote)(['doctor' => $free])['total'])->toBe(0.0)
        ->and(($this->quote)(['doctor' => $free])['lines'][0]['free'])->toBeTrue()
        ->and(($this->quote)(['doctor' => $this->doctor])['total'])->toBe(300.0);
});

test('registration is charged on the first visit only, once, and never to an existing patient', function () {
    ($this->set)('registration', 100);
    ($this->set)('consultation_new', 300);
    ($this->switchOn)();

    $quote = ($this->quote)();
    expect(collect($quote['lines'])->pluck('amount')->all())->toBe([100.0, 300.0]);

    $bill = app(BillingService::class)->createBill($this->clinic, $this->patient, $this->branch, [
        ['item_type' => PatientBillingItem::TYPE_SERVICE, 'description' => 'Registration fee', 'quantity' => 1, 'unit_price' => 100, 'fee_key' => 'registration'],
    ]);
    expect(collect(($this->quote)()['lines'])->pluck('fee_key')->all())->toBe(['consultation_new']);

    ($this->set)('consultation_repeat', 200);
    $old = $this->f->patient('Old', 'Timer');
    ($this->attend)($old);
    expect(collect(($this->quote)(['patient' => $old])['lines'])->pluck('fee_key')->all())->toBe(['consultation_repeat']);
    expect($bill)->toBeInstanceOf(PatientBilling::class);
});

test('the follow-up is free inside the window counted from the last paid consultation of the same case', function () {
    ($this->set)('consultation_follow_up', 100);
    $this->clinic->update(['billing_config' => ['fee_rules_enabled' => true, 'follow_up_free_days' => 7]]);
    ($this->attend)();
    $plan = ($this->plan)('active');
    expect(($this->quote)(['plan' => $plan->id])['total'])->toBe(100.0);

    $bill = app(BillingService::class)->createBill($this->clinic, $this->patient, $this->branch, [
        ['item_type' => PatientBillingItem::TYPE_CONSULTATION, 'description' => 'Consultation', 'quantity' => 1, 'unit_price' => 100, 'fee_key' => 'consultation_follow_up', 'fee_case_id' => $plan->id],
    ]);
    $bill->update(['status' => 'paid']);

    expect(($this->quote)(['plan' => $plan->id])['total'])->toBe(0.0);
    $this->travel(8)->days();
    expect(($this->quote)(['plan' => $plan->id])['total'])->toBe(100.0);
});

test('the backfill writes explicit zero rows for free doctors, none for empty, and a disabled registration fee; and is repeatable', function () {
    $this->doctor->practitionerProfile()->withoutGlobalScopes()->update(['consultation_fee' => 0]);
    $paid = $this->f->doctor('Dr Paid');
    $paid->practitionerProfile()->withoutGlobalScopes()->update(['consultation_fee' => 450]);
    $empty = $this->f->doctor('Dr Empty');
    $empty->practitionerProfile()->withoutGlobalScopes()->update(['consultation_fee' => null]);
    $this->clinic->update(['billing_config' => ['registration_fee' => 120]]);

    $migration = require base_path('database/migrations/2026_12_15_132604_backfill_clinic_fee_versions.php');
    $migration->up();
    $migration->up();

    $rows = fn ($doctor) => ClinicFeeVersion::withoutGlobalScopes()->where('doctor_id', $doctor->id)->get();
    expect($rows($this->doctor))->toHaveCount(3)
        ->and($rows($this->doctor)->every(fn ($r) => (float) $r->amount === 0.0 && $r->is_enabled))->toBeTrue()
        ->and($rows($paid)->pluck('amount')->map(fn ($a) => (float) $a)->unique()->all())->toBe([450.0])
        ->and($rows($empty))->toHaveCount(0);
    $registration = ClinicFeeVersion::withoutGlobalScopes()->where('fee_key', 'registration')->get();
    expect($registration)->toHaveCount(1)->and($registration->first()->is_enabled)->toBeFalse()->and((float) $registration->first()->amount)->toBe(120.0);

    ($this->switchOn)();
    expect(($this->quote)(['doctor' => $this->doctor])['total'])->toBe(0.0)
        ->and(($this->quote)(['doctor' => $empty])['lines'])->toBe([]);
});
