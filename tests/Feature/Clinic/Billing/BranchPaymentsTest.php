<?php

use App\ClinicRole;
use App\Models\Branch;
use App\Models\ClinicMembership;
use App\Models\PatientBilling;
use App\PaymentMethod;
use App\Services\Billing\BranchPayments;
use App\Services\BillingService;
use App\Services\ClinicContext;
use App\Services\ClinicRoleAssignmentService;
use App\Services\PaymentService;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\ReceptionFixture;

/*
 * Phase 1, Package 3: where patients pay. A bill keeps the UPI ID it was made
 * with; a new bill uses the branch's own ID, else the clinic's; changing an ID
 * needs the owner (or an all-branch admin) after a password confirmation, says
 * how many unpaid bills it touches, logs masked IDs, and moves old bills only
 * when asked.
 */

beforeEach(function () {
    $this->f = ReceptionFixture::make();
    $this->clinic = $this->f->clinic;
    $this->other = Branch::factory()->create(['clinic_id' => $this->clinic->id]);
    $this->patient = $this->f->patient('Asha', 'Rao');
    $this->payments = app(BranchPayments::class);
    $this->setClinicUpi = fn (?string $id) => $this->clinic->update(['billing_config' => [...(array) $this->clinic->billing_config, 'upi_id' => $id]]);
    $this->bill = fn (Branch $branch, int $amount = 1000) => app(BillingService::class)->createBill($this->clinic->fresh(), $this->patient, $branch, [['description' => 'Filling', 'quantity' => 1, 'unit_price' => $amount]]);
    $this->ownerSession = withOwnerMode($this->f->session);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->ownerSession);
    // The service reads the signed-in owner's context: a request makes it.
    $this->change = function (?Branch $branch, ?string $upi, bool $migrate = false) {
        $this->actingAs($this->f->owner)->withSession($this->ownerSession)->get('/clinic/login');
        $payload = $branch ? ['branch_id' => $branch->id, 'upi_id' => $upi, 'migrate_open_links' => $migrate] : null;

        return $payload ? ($this->asOwner)()->put(route('admin.settings.branch-payments.update'), $payload) : ($this->asOwner)()->put(route('admin.settings.billing'), ['tax_mode' => 'none', 'tax_percent' => 0, 'payment_methods' => ['cash', 'upi'], 'upi_id' => $upi, 'migrate_open_links' => $migrate]);
    };
});

test('a new bill takes its branch\'s own UPI ID, else the clinic\'s, and keeps it', function () {
    ($this->setClinicUpi)('clinic@okaxis');
    Branch::withoutGlobalScopes()->whereKey($this->other->id)->update(['upi_id' => 'koregaon@okaxis']);

    $main = ($this->bill)($this->f->branch);
    $east = ($this->bill)($this->other->fresh());

    expect($main->fresh()->upi_snapshot)->toBe('clinic@okaxis')->and($east->fresh()->upi_snapshot)->toBe('koregaon@okaxis');
    ($this->setClinicUpi)('changed@okaxis');
    expect($this->payments->upiForBill($main->fresh(), $this->clinic->fresh()))->toBe('clinic@okaxis');
});

test('changing the clinic UPI ID leaves unpaid bills on the old ID, says how many, and logs masked IDs', function () {
    ($this->setClinicUpi)('old@okaxis');
    ($this->bill)($this->f->branch);
    ($this->bill)($this->f->branch, 400);
    $paid = ($this->bill)($this->f->branch, 100);
    app(PaymentService::class)->recordPayment($paid->fresh(), PaymentMethod::Cash, 100);

    expect($this->payments->impact($this->clinic->fresh(), null))->toMatchArray(['bills' => 2, 'amount' => 1400.0]);

    ($this->change)(null, 'new@okaxis')->assertSessionHasNoErrors();

    expect($this->clinic->fresh()->billing_config['upi_id'])->toBe('new@okaxis')
        ->and(PatientBilling::withoutGlobalScopes()->where('upi_snapshot', 'old@okaxis')->count())->toBe(3);
    $log = DB::table('security_audit_logs')->where('event', 'payments.upi_changed')->first();
    expect($log)->not->toBeNull()->and($log->context)->not->toContain('old@okaxis')->not->toContain('new@okaxis')->toContain('ol***@okaxis')
        ->and(json_decode($log->context, true)['unpaid_bills_affected_count'])->toBe(2);
});

test('old unpaid bills move to the new ID only when the owner asks, and that is logged', function () {
    ($this->setClinicUpi)('old@okaxis');
    $bill = ($this->bill)($this->f->branch);

    ($this->change)(null, 'new@okaxis', true)->assertSessionHasNoErrors();

    expect($bill->fresh()->upi_snapshot)->toBe('new@okaxis')
        ->and(DB::table('security_audit_logs')->where('event', 'payments.upi_links_migrated')->count())->toBe(1);
});

test('a branch\'s own ID is changed by the owner; a clinic change leaves branches with their own ID alone', function () {
    ($this->setClinicUpi)('clinic@okaxis');
    Branch::withoutGlobalScopes()->whereKey($this->other->id)->update(['upi_id' => 'koregaon@okaxis']);
    $east = ($this->bill)($this->other->fresh());
    $main = ($this->bill)($this->f->branch);

    expect($this->payments->impact($this->clinic->fresh(), null)['bills'])->toBe(1);
    ($this->change)(null, 'new@okaxis', true)->assertSessionHasNoErrors();
    expect($main->fresh()->upi_snapshot)->toBe('new@okaxis')->and($east->fresh()->upi_snapshot)->toBe('koregaon@okaxis');

    ($this->change)($this->other, 'east2@okaxis')->assertSessionHasNoErrors();
    expect($this->other->fresh()->upi_id)->toBe('east2@okaxis')->and($east->fresh()->upi_snapshot)->toBe('koregaon@okaxis');
});

test('changing where patients pay needs the owner\'s password confirmation, and a branch admin cannot at all', function () {
    ($this->setClinicUpi)('old@okaxis');
    $unconfirmed = $this->actingAs($this->f->owner)->withSession($this->f->session)
        ->put(route('admin.settings.branch-payments.update'), ['branch_id' => $this->other->id, 'upi_id' => 'x@okaxis']);
    expect($unconfirmed->status())->not->toBe(200)->and($this->other->fresh()->upi_id)->toBeNull();

    [$admin, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    ClinicMembership::withoutGlobalScopes()->whereKey($session[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID])->update(['has_all_branches_access' => false]);
    $this->actingAs($admin->fresh())->withSession(withAdminConfirmed($session))
        ->put(route('admin.settings.branch-payments.update'), ['branch_id' => $this->f->branch->id, 'upi_id' => 'x@okaxis'])->assertForbidden();
    expect($this->f->branch->fresh()->upi_id)->toBeNull();

    // An all-branch admin who holds the role at that branch may, once they have confirmed their password.
    [$wide, $wideSession] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    app(ClinicRoleAssignmentService::class)->syncRoles($wide, [ClinicRole::ClinicAdmin->value], [$this->f->branch, $this->other]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($wide->fresh())->withSession($wideSession)->put(route('admin.settings.branch-payments.update'), ['branch_id' => $this->other->id, 'upi_id' => 'wide@okaxis'])->assertForbidden();
    $this->actingAs($wide->fresh())->withSession(withAdminConfirmed($wideSession))->put(route('admin.settings.branch-payments.update'), ['branch_id' => $this->other->id, 'upi_id' => 'wide@okaxis'])->assertSessionHasNoErrors();
    expect($this->other->fresh()->upi_id)->toBe('wide@okaxis');
});

test('a branch can accept its own payment methods; empty goes back to the clinic\'s', function () {
    $this->clinic->update(['billing_config' => [...(array) $this->clinic->billing_config, 'payment_methods' => ['cash', 'upi']]]);
    $payments = app(PaymentService::class);

    ($this->asOwner)()->put(route('admin.settings.branch-payments.update'), ['branch_id' => $this->other->id, 'methods' => ['cash']])->assertSessionHasNoErrors();

    expect($payments->acceptedMethods($this->clinic->fresh(), true, $this->other->id))->toBe([PaymentMethod::Cash])
        ->and($payments->acceptedMethods($this->clinic->fresh(), true, $this->f->branch->id))->toContain(PaymentMethod::Upi);

    ($this->asOwner)()->put(route('admin.settings.branch-payments.update'), ['branch_id' => $this->other->id, 'methods' => []])->assertSessionHasNoErrors();
    expect($payments->acceptedMethods($this->clinic->fresh(), true, $this->other->id))->toContain(PaymentMethod::Upi);
    expect(DB::table('security_audit_logs')->where('event', 'payments.methods_changed')->count())->toBe(2);
});

test('the page shows each scope with how many unpaid bills a change would touch', function () {
    ($this->setClinicUpi)('old@okaxis');
    ($this->bill)($this->f->branch);

    ($this->asOwner)()->get(route('admin.settings.branch-payments'))->assertOk()->assertInertia(fn ($page) => $page
        ->component('ClinicPortal/Settings/BranchPayments')
        ->where('can_change', true)->where('clinic_scope.impact.bills', 1)->has('branches', 2));
});
