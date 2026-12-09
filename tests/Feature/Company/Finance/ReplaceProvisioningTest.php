<?php

use App\Jobs\ProvisionClinicFromDeal;
use App\LeadStatus;
use App\Models\Clinic;
use App\Models\ClinicProvisioningRun;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\ProvisioningRunStatus;
use App\QuotationStatus;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * "Start clinic setup again" — the one governed way to replace a cancelled provisioning run.
 *
 * A retry resumes a failed run; this makes a new one, and only for a Won deal that is paid in full
 * again with no clinic and no other run in flight. Every case below is a way it must say no, plus
 * the one way it says yes.
 */
beforeEach(function () {
    Bus::fake();
    $this->provider = Organization::factory()->provider()->create(['state' => 'Gujarat']);
    $this->admin = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::MasterAdmin]);
    $this->lead = Lead::factory()->create(['organization_id' => $this->provider->id, 'state' => 'Gujarat', 'email' => 'owner@replace.test', 'status' => LeadStatus::QuotationApproved]);
});

/** A ₹11,800 bill, paid in full, then the payment voided: a Won deal with one cancelled run. */
function replaceCancelledDeal(): array
{
    $bill = CompanyQuotation::factory()->create([
        'organization_id' => test()->provider->id, 'lead_id' => test()->lead->id, 'status' => QuotationStatus::Approved,
        'subtotal' => 10000, 'discount' => 0, 'tax' => 1800, 'grand_total' => 11800, 'valid_until' => now()->addDays(10),
    ]);

    test()->actingAs(test()->admin)->post(route('company.finance.payments.store', $bill), ['amount' => 11800, 'gateway' => 'bank_transfer'])->assertSessionHasNoErrors();
    $payment = Payment::where('company_quotation_id', $bill->id)->sole();
    test()->actingAs(test()->admin)->post(route('company.finance.payments.void', $payment), ['reason' => 'Entered against the wrong deal'])->assertSessionHasNoErrors();

    return [$bill->fresh(), ClinicProvisioningRun::where('lead_id', test()->lead->id)->sole()];
}

function replaceRepay(CompanyQuotation $bill): void
{
    test()->actingAs(test()->admin)->post(route('company.finance.payments.store', $bill), ['amount' => 11800, 'gateway' => 'bank_transfer'])->assertSessionHasNoErrors();
}

function replaceRequest(?User $as = null, array $body = [])
{
    return test()->actingAs($as ?? test()->admin)->post(
        route('company.crm.leads.provisioning.replace', test()->lead),
        $body + ['reason' => 'Customer paid again after the bank corrected the entry', 'confirm' => true],
    );
}

it('creates a new run, keeps the cancelled one, and records who asked and why', function () {
    [$bill, $old] = replaceCancelledDeal();
    replaceRepay($bill);
    Bus::fake();

    replaceRequest()->assertSessionHasNoErrors()->assertSessionHas('success');

    $runs = ClinicProvisioningRun::where('lead_id', $this->lead->id)->orderBy('id')->get();
    expect($runs)->toHaveCount(2)
        ->and($runs[0]->id)->toBe($old->id)
        ->and($runs[0]->status)->toBe(ProvisioningRunStatus::Cancelled)
        ->and($runs[1]->status)->toBe(ProvisioningRunStatus::Queued)
        ->and($runs[1]->idempotency_key)->toBe('lead:'.$this->lead->id.':replacement:2');
    Bus::assertDispatched(ProvisionClinicFromDeal::class, 1);

    $audit = SecurityAuditLog::where('event', 'provisioning.replacement_started')->sole();
    expect($audit->context['reason'])->toBe('Customer paid again after the bank corrected the entry')
        ->and($audit->context['lead_id'])->toBe($this->lead->id)
        ->and($audit->actor_user_id)->toBe($this->admin->id)
        ->and($audit->occurred_at)->not->toBeNull();
});

it('starts one run when the button is pressed twice', function () {
    [$bill] = replaceCancelledDeal();
    replaceRepay($bill);
    Bus::fake();

    replaceRequest()->assertSessionHasNoErrors();
    replaceRequest()->assertSessionHasErrors('provisioning');

    expect(ClinicProvisioningRun::where('lead_id', $this->lead->id)->count())->toBe(2);
    Bus::assertDispatched(ProvisionClinicFromDeal::class, 1);
    expect(SecurityAuditLog::where('event', 'provisioning.replacement_started')->count())->toBe(1);
});

it('refuses a staff member without account authority and starts nothing', function () {
    [$bill] = replaceCancelledDeal();
    replaceRepay($bill);
    Bus::fake();

    $rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->provider->id,
    ]), ['view-crm', 'view-leads', 'manage-quotations']);

    replaceRequest($rep)->assertForbidden();

    expect(ClinicProvisioningRun::where('lead_id', $this->lead->id)->count())->toBe(1);
    Bus::assertNothingDispatched();
});

it('needs a reason and an explicit confirmation', function () {
    [$bill] = replaceCancelledDeal();
    replaceRepay($bill);

    replaceRequest(null, ['confirm' => false])->assertSessionHasErrors('confirm');
    replaceRequest(null, ['reason' => 'ok'])->assertSessionHasErrors('reason');
    replaceRequest(null, ['reason' => ''])->assertSessionHasErrors('reason');

    expect(ClinicProvisioningRun::where('lead_id', $this->lead->id)->count())->toBe(1);
});

it('refuses while the deal is not paid in full again, so an unpaid customer is never set up', function () {
    replaceCancelledDeal();
    Bus::fake();

    replaceRequest()->assertSessionHasErrors('provisioning');

    expect(ClinicProvisioningRun::where('lead_id', $this->lead->id)->count())->toBe(1);
    Bus::assertNotDispatched(ProvisionClinicFromDeal::class);
});

it('refuses while another run is queued or running', function (ProvisioningRunStatus $status) {
    [$bill] = replaceCancelledDeal();
    replaceRepay($bill);
    ClinicProvisioningRun::create([
        'lead_id' => $this->lead->id, 'idempotency_key' => 'lead:'.$this->lead->id.':manual', 'source' => 'test', 'status' => $status,
        'requested_by' => $this->admin->id,
    ]);

    replaceRequest()->assertSessionHasErrors('provisioning');

    expect(ClinicProvisioningRun::where('lead_id', $this->lead->id)->count())->toBe(2);
})->with([ProvisioningRunStatus::Queued, ProvisioningRunStatus::Running]);

it('refuses when an earlier run is not cancelled, because that one is a retry, not a replacement', function () {
    [$bill, $run] = replaceCancelledDeal();
    replaceRepay($bill);
    $run->update(['status' => ProvisioningRunStatus::Failed]);

    replaceRequest()->assertSessionHasErrors('provisioning');

    expect(ClinicProvisioningRun::where('lead_id', $this->lead->id)->count())->toBe(1);
});

it('refuses when a clinic already exists for the deal', function () {
    [$bill, $run] = replaceCancelledDeal();
    replaceRepay($bill);
    $run->update(['clinic_id' => Clinic::factory()->create()->id]);

    replaceRequest()->assertSessionHasErrors('provisioning');

    expect(ClinicProvisioningRun::where('lead_id', $this->lead->id)->count())->toBe(1);
});

it('refuses when the deal is no longer Won', function () {
    [$bill] = replaceCancelledDeal();
    replaceRepay($bill);
    $this->lead->forceFill(['status' => LeadStatus::Contacted])->save();

    replaceRequest()->assertSessionHasErrors('provisioning');

    expect(ClinicProvisioningRun::where('lead_id', $this->lead->id)->count())->toBe(1);
});

it('refuses a deal that never had a run', function () {
    replaceRequest()->assertSessionHasErrors('provisioning');

    expect(ClinicProvisioningRun::where('lead_id', $this->lead->id)->count())->toBe(0);
});
