<?php

namespace App\Http\Controllers\Clinic;

use App\BillingStatus;
use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\InsuranceClaim;
use App\Models\PatientBilling;
use App\Services\Billing\InsuranceClaims;
use App\Services\ClinicContext;
use App\Support\BillingTabs;
use App\Support\ClinicAccess\ClinicAccess;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Billing → Insurance: the claims of the branches this member reads the ledger
 * of. Sending and deciding a claim needs `billing.create` at the bill's
 * branch; recording the insurer's money needs `payment.collect` there.
 */
class InsuranceClaimController extends Controller
{
    private const STATUSES = [InsuranceClaim::SENT, InsuranceClaim::APPROVED, InsuranceClaim::PAID, InsuranceClaim::REJECTED];

    public function __construct(protected ClinicContext $clinicContext, protected InsuranceClaims $claims) {}

    public function index(Request $request): Response
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $branches = $this->branches($request, ClinicPermission::BillingView);
        $creates = $this->branches($request, ClinicPermission::BillingCreate);
        $collects = $this->branches($request, ClinicPermission::PaymentCollect);
        $status = in_array($request->query('status'), self::STATUSES, true) ? (string) $request->query('status') : null;

        $all = fn (): Builder => InsuranceClaim::query()->where('clinic_id', $clinic->id)->whereIn('branch_id', $branches);
        $totals = $all()->selectRaw('status, count(*) as claims, sum(coalesce(approved_amount, claimed_amount)) as amount')->groupBy('status')->toBase()->get()->keyBy('status');

        return Inertia::render('ClinicPortal/Billing/Claims', [
            'claims' => $all()->when($status, fn (Builder $q) => $q->where('status', $status))->with(['patient', 'bill:id,billing_number,outstanding_balance'])
                ->latest('id')->paginate(24)->withQueryString()
                ->through(fn (InsuranceClaim $claim) => [
                    'id' => $claim->id,
                    'patient' => ['name' => $claim->patient?->name ?? 'Patient', 'url' => route('clinic.patients.show', $claim->patient_id)],
                    'bill' => $claim->bill?->billing_number,
                    'insurer' => $claim->insurer,
                    'policy_number' => $claim->policy_number,
                    'claim_number' => $claim->claim_number,
                    'claimed' => (float) $claim->claimed_amount,
                    'approved' => $claim->approved_amount === null ? null : (float) $claim->approved_amount,
                    'status' => $claim->status,
                    'note' => $claim->note,
                    'sent_on' => $claim->created_at->toIso8601String(),
                    'decide_url' => $claim->status === InsuranceClaim::SENT && in_array($claim->branch_id, $creates, true) ? route('clinic.billing.claims.update', $claim->id, false) : null,
                    'paid_url' => $claim->status === InsuranceClaim::APPROVED && in_array($claim->branch_id, $collects, true) ? route('clinic.billing.claims.update', $claim->id, false) : null,
                ]),
            'totals' => collect(self::STATUSES)->mapWithKeys(fn (string $key) => [$key => ['claims' => (int) ($totals[$key]->claims ?? 0), 'amount' => (float) ($totals[$key]->amount ?? 0)]])->all(),
            // Bills with money due and no claim already waiting.
            'bills' => PatientBilling::query()->where('clinic_id', $clinic->id)->whereIn('branch_id', $creates)
                ->whereIn('status', [BillingStatus::Pending->value, BillingStatus::PartiallyPaid->value])->where('outstanding_balance', '>', 0)
                ->whereNotIn('id', InsuranceClaim::query()->where('clinic_id', $clinic->id)->whereIn('status', InsuranceClaim::OPEN)->select('patient_billing_id'))
                ->with('patient')->latest('id')->limit(200)->get()
                ->map(fn (PatientBilling $bill) => ['id' => $bill->id, 'number' => $bill->billing_number, 'patient' => $bill->patient?->name ?? 'Patient', 'due' => (float) $bill->outstanding_balance])->all(),
            'filters' => ['status' => $status],
            'store_url' => route('clinic.billing.claims.store', [], false),
            'tabs' => BillingTabs::for(app(ClinicAccess::class), array_filter(['clinic' => $request->route('clinic')], fn ($value) => is_string($value))),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bill_id' => ['required', 'integer'],
            'insurer' => ['required', 'string', 'max:120'],
            'policy_number' => ['nullable', 'string', 'max:60'],
            'claim_number' => ['nullable', 'string', 'max:60'],
            'claimed_amount' => ['required', 'numeric', 'gt:0'],
        ]);
        $bill = PatientBilling::query()->where('clinic_id', $this->clinicContext->clinic()->id)->findOrFail($data['bill_id']);
        abort_unless(in_array($bill->branch_id, $this->branches($request, ClinicPermission::BillingCreate), true), 403);

        return $this->attempt(function () use ($bill, $data, $request) {
            $this->claims->send($bill, $data, $request->user());

            return back()->with('success', 'Claim saved.');
        });
    }

    public function update(Request $request, int $claim): RedirectResponse
    {
        $found = InsuranceClaim::query()->where('clinic_id', $this->clinicContext->clinic()->id)->findOrFail($claim);
        $data = $request->validate([
            'action' => ['required', Rule::in(['approve', 'reject', 'paid'])],
            'amount' => ['required_if:action,approve', 'nullable', 'numeric', 'gt:0'],
            'reason' => ['required_if:action,reject', 'nullable', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
        ], ['reason.required_if' => 'Say why the insurer refused it.']);
        $permission = $data['action'] === 'paid' ? ClinicPermission::PaymentCollect : ClinicPermission::BillingCreate;
        abort_unless(in_array($found->branch_id, $this->branches($request, $permission), true), 403);

        return $this->attempt(function () use ($found, $data) {
            match ($data['action']) {
                'approve' => $this->claims->approve($found, (float) $data['amount']),
                'reject' => $this->claims->reject($found, (string) $data['reason']),
                'paid' => $this->claims->markPaid($found, $data['reference'] ?? null, $this->clinicContext->currentEmployee()),
            };

            return back()->with('success', 'Claim updated.');
        });
    }

    /** @return list<int> the branches where this member has that right */
    private function branches(Request $request, ClinicPermission $permission): array
    {
        $membership = $this->clinicContext->membership() ?? abort(403);

        return Branch::query()->withoutGlobalScopes()->where('clinic_id', $this->clinicContext->clinic()->id)->get()
            ->filter(fn (Branch $branch) => $membership->hasAccessToBranch($branch) && $request->user()->hasClinicPermissionAt($permission, $branch))
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** @param  Closure(): RedirectResponse  $action */
    private function attempt(Closure $action): RedirectResponse
    {
        try {
            return $action();
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withErrors(['claim' => $e->getMessage()]);
        }
    }
}
