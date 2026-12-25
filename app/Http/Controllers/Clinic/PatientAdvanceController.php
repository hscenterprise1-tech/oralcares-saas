<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Patient;
use App\Models\PatientBilling;
use App\PaymentMethod;
use App\Services\Billing\PatientAdvances;
use App\Services\ClinicContext;
use App\Services\OwnerMode\OwnerMode;
use App\Services\PaymentService;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Taking an advance, using it on a bill, and giving it back. Each needs the
 * same permission as the money action it is: collecting for the first two,
 * refunding (with Owner Mode, as refunds do) for the last.
 */
class PatientAdvanceController extends Controller
{
    public function __construct(protected ClinicContext $clinicContext, protected PatientAdvances $advances, protected PaymentService $payments) {}

    public function store(Request $request, Patient $patient): RedirectResponse
    {
        $branch = $this->branchFor($patient, ClinicPermission::PaymentCollect);
        $data = $this->validated($request);
        $method = $this->method($data['method'], $request, $branch);

        return $this->attempt(function () use ($patient, $branch, $method, $data) {
            $entry = $this->advances->deposit($patient, $branch, $method, (float) $data['amount'], $data['note'] ?? null, $this->clinicContext->currentEmployee(), $data['idempotency_key']);

            return back()->with('success', "Advance received (receipt {$entry->receipt_number}).");
        });
    }

    public function giveBack(Request $request, Patient $patient): RedirectResponse
    {
        $branch = $this->branchFor($patient, ClinicPermission::RefundProcess);
        app(OwnerMode::class)->requireForSensitiveAction($request->user(), 'billing.refund', OwnerMode::STANDARD, ['patient_id' => $patient->id, 'branch_id' => $branch->id]);
        $data = $this->validated($request);
        $method = $this->method($data['method'], $request, $branch);

        return $this->attempt(function () use ($patient, $branch, $method, $data) {
            $this->advances->giveBack($patient, $branch, $method, (float) $data['amount'], $data['note'] ?? null, $this->clinicContext->currentEmployee(), $data['idempotency_key']);

            return back()->with('success', 'Advance given back.');
        });
    }

    public function apply(Request $request, Patient $patient): RedirectResponse
    {
        abort_unless($patient->clinic_id === $this->clinicContext->clinic()?->id, 404);
        $this->authorize('handleMoney', $patient);
        $data = $request->validate(['bill_id' => ['required', 'integer'], 'amount' => ['required', 'numeric', 'gt:0']]);
        $bill = PatientBilling::query()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)->findOrFail($data['bill_id']);
        $this->assertMember($request, $bill->branch_id, ClinicPermission::PaymentCollect);

        return $this->attempt(function () use ($bill, $data) {
            $payment = $this->advances->useOn($bill, (float) $data['amount'], $this->clinicContext->currentEmployee());

            return back()->with('success', "Paid from the advance (receipt {$payment->receipt_number}).");
        });
    }

    /** The branch the money is handled at: the one the member is working in. */
    private function branchFor(Patient $patient, ClinicPermission $permission): Branch
    {
        abort_unless($patient->clinic_id === $this->clinicContext->clinic()?->id, 404);
        $this->authorize('handleMoney', $patient);
        $branch = $this->clinicContext->branch() ?? abort(403);
        $this->assertMember(request(), $branch->id, $permission);

        return $branch;
    }

    private function assertMember(Request $request, ?int $branchId, ClinicPermission $permission): void
    {
        $membership = $this->clinicContext->membership() ?? abort(403);
        $branch = $branchId ? Branch::query()->withoutGlobalScopes()->find($branchId) : null;
        abort_unless($branch && $membership->hasAccessToBranch($branch) && $request->user()->hasClinicPermissionAt($permission, $branch), 403);
    }

    /** @return array{amount: numeric-string, method: string, note?: string|null, idempotency_key: string} */
    private function validated(Request $request): array
    {
        return $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:10000000'],
            'method' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:80'],
        ]);
    }

    private function method(string $value, Request $request, Branch $branch): PaymentMethod
    {
        $method = PaymentMethod::tryFrom($value);
        abort_unless($method && $this->payments->mayRecord($this->clinicContext->clinic(), $request->user(), $branch->id, $method), 422, 'Choose how the money changes hands.');

        return $method;
    }

    /** @param  Closure(): RedirectResponse  $action */
    private function attempt(Closure $action): RedirectResponse
    {
        try {
            return $action();
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withErrors(['amount' => $e->getMessage()]);
        }
    }
}
