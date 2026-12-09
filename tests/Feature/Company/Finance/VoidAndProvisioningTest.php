<?php

declare(strict_types=1);

use App\Jobs\ProvisionClinicFromDeal;
use App\LeadStatus;
use App\Models\Clinic;
use App\Models\ClinicProvisioningRun;
use App\Models\CommercialPayment;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\ProvisioningRunStatus;
use App\QuotationStatus;
use App\Services\Provisioning\ClinicProvisioning;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

beforeEach(function () {
    Bus::fake();
    $this->provider = Organization::factory()->provider()->create(['state' => 'Gujarat']);
    $this->admin = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::MasterAdmin]);
    $this->lead = Lead::factory()->create(['organization_id' => $this->provider->id, 'state' => 'Gujarat', 'email' => 'owner@void-rules.test', 'status' => LeadStatus::QuotationApproved]);
});

/** A ₹11,800 bill paid in full: the deal becomes Won and a provisioning run is queued. */
function paidInFullDeal(Lead $lead): array
{
    $bill = CompanyQuotation::factory()->create([
        'organization_id' => test()->provider->id, 'lead_id' => $lead->id, 'status' => QuotationStatus::Approved,
        'subtotal' => 10000, 'discount' => 0, 'tax' => 1800, 'grand_total' => 11800, 'valid_until' => now()->addDays(10),
    ]);

    test()->actingAs(test()->admin)->post(route('company.finance.payments.store', $bill), ['amount' => 11800, 'gateway' => 'bank_transfer'])->assertSessionHasNoErrors();

    return [$bill, Payment::where('company_quotation_id', $bill->id)->sole(), ClinicProvisioningRun::where('lead_id', $lead->id)->sole()];
}

function voidIt(Payment $payment)
{
    return test()->actingAs(test()->admin)->post(route('company.finance.payments.void', $payment), ['reason' => 'Entered against the wrong deal']);
}

it('cancels a queued run when the payment that started it is voided, and the deal stays Won', function () {
    [$bill, $payment, $run] = paidInFullDeal($this->lead);
    expect($run->status)->toBe(ProvisioningRunStatus::Queued)->and($this->lead->fresh()->status)->toBe(LeadStatus::Won);

    voidIt($payment)->assertSessionHasNoErrors();

    expect($payment->fresh()->status)->toBe('voided')
        ->and($run->fresh()->status)->toBe(ProvisioningRunStatus::Cancelled)
        ->and($run->fresh()->finished_at)->not->toBeNull()
        ->and($this->lead->fresh()->status)->toBe(LeadStatus::Won)
        ->and(SecurityAuditLog::where('event', 'finance.payment_voided')->sole()->context['provisioning'])->toBe('cancelled')
        ->and(SecurityAuditLog::where('event', 'provisioning.cancelled_by_void')->count())->toBe(1);
});

it('cancels a failed run that built no clinic', function () {
    [, $payment, $run] = paidInFullDeal($this->lead);
    $run->update(['status' => ProvisioningRunStatus::Failed, 'last_error' => 'The deal has no owner email.']);

    voidIt($payment)->assertSessionHasNoErrors();

    expect($run->fresh()->status)->toBe(ProvisioningRunStatus::Cancelled)->and($payment->fresh()->status)->toBe('voided');
});

it('refuses while the run is running, and changes nothing', function () {
    [, $payment, $run] = paidInFullDeal($this->lead);
    $run->update(['status' => ProvisioningRunStatus::Running]);

    voidIt($payment)->assertSessionHasErrors('reason');

    expect($payment->fresh()->status)->toBe('successful')->and($run->fresh()->status)->toBe(ProvisioningRunStatus::Running);
});

it('refuses once this deal\'s own run has built the clinic, however the run ended', function (array $state) {
    [, $payment, $run] = paidInFullDeal($this->lead);
    $clinic = Clinic::factory()->create();
    $attributes = $state['clinic'] ? ['clinic_id' => $clinic->id] : [];

    $run->update(['status' => $state['status']] + $attributes);

    if ($state['linked']) {
        $this->lead->forceFill(['customer_organization_id' => $this->provider->id])->save();
    }

    voidIt($payment)->assertSessionHasErrors('reason');

    expect($payment->fresh()->status)->toBe('successful')
        ->and($run->fresh()->status)->toBe($state['status'])
        ->and($this->lead->fresh()->status)->toBe(LeadStatus::Won);
})->with([
    'succeeded' => [['status' => ProvisioningRunStatus::Succeeded, 'clinic' => true, 'linked' => true]],
    'failed after the tenant stage' => [['status' => ProvisioningRunStatus::Failed, 'clinic' => true, 'linked' => true]],
    'failed, clinic made but not yet recorded on the run' => [['status' => ProvisioningRunStatus::Failed, 'clinic' => false, 'linked' => true]],
]);

it('lets a renewal payment be voided without touching the clinic that was already there', function () {
    $existing = Organization::factory()->create();
    $this->lead->forceFill(['customer_organization_id' => $existing->id])->save();
    [, $payment, $run] = paidInFullDeal($this->lead);

    expect($run->source)->toBe(ClinicProvisioningRun::SOURCE_EXISTING_CUSTOMER);

    $clinic = Clinic::factory()->create();
    $run->update(['status' => ProvisioningRunStatus::Succeeded, 'clinic_id' => $clinic->id, 'organization_id' => $existing->id]);

    voidIt($payment)->assertSessionHasNoErrors();

    expect($payment->fresh()->status)->toBe('voided')
        ->and($run->fresh()->status)->toBe(ProvisioningRunStatus::Succeeded)
        ->and($run->fresh()->clinic_id)->toBe($clinic->id)
        ->and($this->lead->fresh()->status)->toBe(LeadStatus::Won)
        ->and(SecurityAuditLog::where('event', 'finance.payment_voided')->sole()->context['provisioning'])->toBe('none');
});

it('keeps the original payment, its cancelling entry, the actor and the reason, and reopens the balance', function () {
    [$bill, $payment] = paidInFullDeal($this->lead);

    voidIt($payment)->assertSessionHasNoErrors();

    $entries = CommercialPayment::query()->orderBy('id')->get();

    expect($entries)->toHaveCount(2)
        ->and($entries[1]->payment_type)->toBe(CommercialPayment::TYPE_VOID)
        ->and($entries[1]->reverses_id)->toBe($entries[0]->id)
        ->and($entries[1]->recorded_by)->toBe($this->admin->id)
        ->and($entries[1]->reason)->toBe('Entered against the wrong deal')
        ->and(round((float) CommercialPayment::sum(CommercialPayment::netExpression()), 2))->toBe(0.0)
        ->and($payment->fresh()->only(['voided_by', 'void_reason']))->toEqual(['voided_by' => $this->admin->id, 'void_reason' => 'Entered against the wrong deal']);
});

it('never revives a cancelled run, whether the deal is paid again or moved to Won again', function () {
    [, $payment, $run] = paidInFullDeal($this->lead);
    voidIt($payment)->assertSessionHasNoErrors();
    Bus::fake();

    $again = app(ClinicProvisioning::class)->requestForWonDeal($this->lead->fresh(), $this->admin);

    expect($again->id)->toBe($run->id)->and($again->status)->toBe(ProvisioningRunStatus::Cancelled)
        ->and(ClinicProvisioningRun::count())->toBe(1);
    Bus::assertNotDispatched(ProvisionClinicFromDeal::class);
    expect(fn () => app(ClinicProvisioning::class)->retry($run->fresh()))->toThrow(DomainException::class);
});

it('starts a safe new run only on explicit request, as a separate run with its own key', function () {
    [$bill, $payment, $run] = paidInFullDeal($this->lead);
    voidIt($payment)->assertSessionHasNoErrors();
    Bus::fake();

    expect(fn () => app(ClinicProvisioning::class)->startReplacement($this->lead->fresh(), $this->admin))->toThrow(DomainException::class, 'paid');

    $this->actingAs($this->admin)->post(route('company.finance.payments.store', $bill->fresh()), ['amount' => 11800, 'gateway' => 'bank_transfer'])->assertSessionHasNoErrors();

    $new = app(ClinicProvisioning::class)->startReplacement($this->lead->fresh(), $this->admin);

    expect($new->id)->not->toBe($run->id)
        ->and($new->idempotency_key)->toBe('lead:'.$this->lead->id.':replacement:2')
        ->and($new->status)->toBe(ProvisioningRunStatus::Queued)
        ->and($run->fresh()->status)->toBe(ProvisioningRunStatus::Cancelled);
    Bus::assertDispatched(ProvisionClinicFromDeal::class, 1);

    expect(fn () => app(ClinicProvisioning::class)->startReplacement($this->lead->fresh(), $this->admin))->toThrow(DomainException::class);
});

it('refuses a replacement while a run is live or the deal is not Won', function () {
    [, , $run] = paidInFullDeal($this->lead);

    expect(fn () => app(ClinicProvisioning::class)->startReplacement($this->lead->fresh(), $this->admin))->toThrow(DomainException::class);

    $run->update(['status' => ProvisioningRunStatus::Cancelled]);
    $this->lead->forceFill(['status' => LeadStatus::Contacted])->save();

    expect(fn () => app(ClinicProvisioning::class)->startReplacement($this->lead->fresh(), $this->admin))->toThrow(DomainException::class, 'not Won');
});

it('does nothing to provisioning for a part payment that never won the deal', function () {
    $bill = CompanyQuotation::factory()->create([
        'organization_id' => $this->provider->id, 'lead_id' => $this->lead->id, 'status' => QuotationStatus::Approved,
        'subtotal' => 10000, 'discount' => 0, 'tax' => 1800, 'grand_total' => 11800, 'valid_until' => now()->addDays(10),
    ]);
    $this->actingAs($this->admin)->post(route('company.finance.payments.store', $bill), ['amount' => 4800, 'gateway' => 'bank_transfer'])->assertSessionHasNoErrors();

    voidIt(Payment::where('company_quotation_id', $bill->id)->sole())->assertSessionHasNoErrors();

    expect(ClinicProvisioningRun::count())->toBe(0);
});
