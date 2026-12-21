<?php

namespace App\Http\Controllers\Company\Crm;

use App\ActivityType;
use App\BillingCycle;
use App\Http\Controllers\Controller;
use App\Models\CommercialInvoice;
use App\Models\CompanyPlan;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\Payment;
use App\PaymentMethod;
use App\QuotationStatus;
use App\Services\CommercialLedgerService;
use App\Services\CompanyDocumentService;
use App\Services\CRM\CommercialPageService;
use App\Services\CRM\PlanPricingService;
use App\Services\Finance\PaymentRecorder;
use App\Services\LeadWorkspaceService;
use App\Services\Payments\Gateways\GatewayException;
use App\Services\Payments\OnlinePaymentService;
use App\Services\QuotationApprovalService;
use App\Support\Specialty\PlanSpecialty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;

class QuotationController extends Controller
{
    public function __construct(
        protected LeadWorkspaceService $workspaceService,
        protected QuotationApprovalService $approvals,
        protected CommercialPageService $page,
        protected CompanyDocumentService $documents,
    ) {}

    /**
     * Display Quotation Command Center Index Page.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', CompanyQuotation::class);

        /*
         * Served from CommercialPageService rather than the lead workspace: the
         * module has to answer "what have we billed and who has paid?", and the
         * old payload knew only about proposals — money arrived pre-formatted
         * as strings and agreements were not in it at all.
         */
        return Inertia::render('Company/Crm/Commercial/Index', $this->page->listPayload(
            $request->user(),
            $request->only(['search', 'status', 'new']),
        ));
    }

    /**
     * Store a new proposal in draft mode.
     */
    /**
     * Raise a quotation, from the quotations page or from a deal.
     *
     * The deal route carries the lead in the URL — `leads/{lead}/create-quotation`
     * — and this method only ever read `lead_id` from the body, so raising a
     * quotation from a deal failed validation every time. The modal showed no
     * error for a field it does not have, so the button did nothing at all.
     */
    public function store(Request $request, ?Lead $lead = null)
    {
        Gate::authorize('create', CompanyQuotation::class);

        if ($lead?->exists) {
            $request->merge(['lead_id' => $lead->id]);
        }

        $validated = $request->validate([
            'lead_id' => 'required|exists:leads,id',
            /* What is sold is a package: its price is the quotation's price. */
            'company_plan_id' => 'required|exists:company_plans,id',
            'billing_cycle' => ['nullable', Rule::enum(BillingCycle::class)],
            'valid_until' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
            'terms' => 'nullable|string|max:2000',
            /*
             * GST is computed, not typed in — see
             * `LeadWorkspaceService::saveItemsAndCalculateTotals()`. This is
             * an escape hatch for the rare quotation that genuinely needs a
             * non-standard rate, not a routine field; nothing in the create
             * form sends it today.
             */
            'gst_rate' => 'nullable|numeric|min:0|max:100',
            /*
             * The package builder: additional seats beyond the plan's own
             * `max_users`, and any catalogue add-ons riding on it. Nothing
             * before Phase 2B ever sent either field, so their presence is
             * exactly what decides whether `LeadWorkspaceService::
             * buildPackageLineItems()` expands the plan, or the older
             * single-line-from-plan behaviour below still applies.
             */
            'additional_users' => 'nullable|integer|min:0',
            /* How big the clinic is: what decides the doctors and branches beyond the package's own. */
            'doctors' => 'nullable|integer|min:0|max:100000',
            'branches' => 'nullable|integer|min:0|max:100000',
            'addon_ids' => 'nullable|array',
            'addon_ids.*' => 'integer|exists:company_package_addons,id',
            'payment_terms' => 'nullable|string|max:2000',
            'implementation_terms' => 'nullable|string|max:2000',
            'support_terms' => 'nullable|string|max:2000',
            'cancellation_terms' => 'nullable|string|max:2000',
        ], [
            'company_plan_id.required' => 'Choose the package being sold — the price comes from it.',
        ]);

        $lead = Lead::findOrFail($validated['lead_id']);

        if (Gate::denies('update', $lead)) {
            abort(403, 'Unauthorized to raise a quotation for this lead.');
        }

        $companyPlan = CompanyPlan::findOrFail($validated['company_plan_id']);

        /* A Dental deal is not quoted the Physio package, whatever the request says. */
        $specialty = app(PlanSpecialty::class);

        if (! $specialty->fitsLead($companyPlan, $lead)) {
            throw ValidationException::withMessages(['company_plan_id' => $specialty->refusal($companyPlan, $lead)]);
        }

        /*
         * The package alone prices the quotation: a typed amount or a custom line
         * would make two deals for the same package worth different amounts. The
         * rep picks only how long it is sold for.
         */
        $items = [];
        $validated['billing_cycle'] = $validated['billing_cycle'] ?? config('commercial.default_term');

        try {
            $quotation = $this->workspaceService->createQuotation(
                $lead,
                $validated,
                $items,
                $request->user()
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['items' => $e->getMessage()])->withInput();
        }

        return back()->with('success', "Quotation {$quotation->quotation_number} generated successfully in Draft mode.");
    }

    /**
     * Open deals matching what was typed into the new quotation's deal picker.
     */
    public function dealOptions(Request $request): JsonResponse
    {
        Gate::authorize('create', CompanyQuotation::class);

        $validated = $request->validate(['q' => 'nullable|string|max:100']);

        return response()->json([
            'deals' => $this->page->searchPickableLeads($request->user(), (string) ($validated['q'] ?? '')),
        ]);
    }

    /**
     * Every active package priced for one deal's clinic, so the quotation is
     * built from what that clinic needs rather than from the catalogue price.
     */
    public function planOptions(Lead $lead, PlanPricingService $pricing): JsonResponse
    {
        Gate::authorize('update', $lead);

        $counts = $pricing->facilityCounts($lead);
        $doctors = request()->integer('doctors', $counts['doctors'] ?? 0);
        $branches = request()->integer('branches', $counts['branches']);

        return response()->json([
            'recorded_doctors' => $counts['doctors'],
            'doctors' => $doctors,
            'branches' => $branches,
            'prices_include_gst' => (bool) config('commercial.prices_include_gst'),
            /* What they tried: the quote that follows a trial is, nine times in ten, for that package. */
            'trial_plan_id' => $lead->trials()->whereNotNull('company_plan_id')->latest('id')->value('company_plan_id'),
            /* Only the packages this deal's clinic may be sold: its own specialty's, and the general ones. */
            'options' => $pricing->options(
                app(PlanSpecialty::class)->forLead(CompanyPlan::where('is_active', true)->get(), $lead),
                $doctors,
                $branches
            ),
        ]);
    }

    /**
     * Show quotation detail workspace.
     */
    public function show(Request $request, CompanyQuotation $quotation)
    {
        Gate::authorize('view', $quotation);

        return Inertia::render('Company/Crm/Commercial/Show', array_merge(
            $this->page->detailPayload($quotation, $request->user()),
            /*
             * The approval state carries the discount threshold and why an
             * approval is or is not required — commercial policy the payload
             * builder has no business duplicating.
             */
            ['approval' => $this->approvals->state($quotation, $request->user())],
        ));
    }

    /**
     * Stream the quotation as a real PDF.
     *
     * Rendered from the exact same Blade template as the printable HTML route,
     * so the two can never disagree on a figure — one template, two renderers.
     */
    public function pdf(CompanyQuotation $quotation)
    {
        Gate::authorize('view', $quotation);

        return $this->documents->pdf(
            'crm.quotation_printable',
            $this->documents->quotation($quotation),
            $this->documents->filename($quotation->quotation_number, "quotation-{$quotation->id}", "-v{$quotation->version}"),
            "Quotation {$quotation->quotation_number} (v{$quotation->version})",
            (string) $quotation->quotation_number,
        );
    }

    /**
     * Update draft quotation.
     */
    public function update(Request $request, CompanyQuotation $quotation)
    {
        Gate::authorize('update', $quotation);

        $validated = $request->validate([
            'valid_until' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
            'terms' => 'nullable|string|max:2000',
            'items' => 'nullable|array',
        ]);

        /*
         * Notes and terms stay editable on a locked quotation — they are not
         * the commercial terms. Only the money is fixed.
         *
         * There is deliberately no `status` field here. Every real status
         * change — send, approve, reject, the discount-approval revocation —
         * has its own endpoint that runs it through
         * `QuotationStateMachine::ensure()`; a generic "update" accepting an
         * arbitrary status string would let a caller skip that guard
         * entirely, which is exactly the alternate unguarded path the
         * transition guard exists to close.
         */
        if (! empty($validated['items'])) {
            if ($quotation->isFinanciallyLocked()) {
                return back()->withErrors([
                    'items' => 'This quotation has been settled and invoiced, so its line items are fixed. Revise it to quote something different.',
                ]);
            }

            /* Prices come from the package: a different price means a different package, which is a revision. */
            return back()->withErrors([
                'items' => 'Prices come from the package and cannot be typed in. Revise the quotation to change the package; ask for a discount to lower the price.',
            ]);
        }

        $updateData = [];
        if (array_key_exists('notes', $validated)) {
            $updateData['notes'] = $validated['notes'];
        }
        if (! empty($validated['valid_until'])) {
            $updateData['valid_until'] = $validated['valid_until'];
        }
        if (! empty($validated['terms'])) {
            $updateData['terms'] = $validated['terms'];
        }

        if (! empty($updateData)) {
            CompanyQuotation::where('id', $quotation->id)->update($updateData);

            if ($quotation->lead) {
                $quotation->lead->activities()->create([
                    'user_id' => $request->user()?->id,
                    'type' => ActivityType::Quotation,
                    'description' => "Quotation updated: {$quotation->quotation_number}",
                ]);
            }
        }

        return back()->with('success', "Quotation {$quotation->quotation_number} updated successfully.");
    }

    /**
     * Create a revised version (v2, v3) of a proposal.
     */
    public function revise(Request $request, CompanyQuotation $quotation)
    {
        Gate::authorize('update', $quotation);

        $validated = $request->validate([
            'company_plan_id' => 'required|exists:company_plans,id',
            'doctors' => 'nullable|integer|min:0|max:100000',
            'branches' => 'nullable|integer|min:0|max:100000',
            'valid_until' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
            'terms' => 'nullable|string|max:2000',
            'gst_rate' => 'nullable|numeric|min:0|max:100',
            'billing_cycle' => ['nullable', Rule::enum(BillingCycle::class)],
        ], [
            'company_plan_id.required' => 'Choose the package being sold — the price comes from it.',
        ]);

        $plan = CompanyPlan::findOrFail($validated['company_plan_id']);

        if ($quotation->lead && ! app(PlanSpecialty::class)->fitsLead($plan, $quotation->lead)) {
            throw ValidationException::withMessages(['company_plan_id' => app(PlanSpecialty::class)->refusal($plan, $quotation->lead)]);
        }

        /* The package alone prices a revision; the seats and add-ons already on the quotation carry over. */
        $quotation->loadMissing('items');
        /* A revision keeps the term it was quoted for unless another is picked. */
        $validated['billing_cycle'] = $validated['billing_cycle'] ?? $quotation->billing_cycle?->value;
        $validated['additional_users'] = (int) $quotation->items->where('item_type', 'additional_users')->sum('quantity');
        $validated['addon_ids'] = $quotation->items->where('item_type', 'addon')->pluck('company_package_addon_id')->filter()->values()->all();

        try {
            $revised = $this->workspaceService->reviseQuotation(
                $quotation,
                [],
                $validated,
                $request->user()
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['company_plan_id' => $e->getMessage()]);
        }

        return back()->with('success', "Quotation revised to version v{$revised->version}.");
    }

    /**
     * Send commercial quotation to client.
     */
    public function send(Request $request, CompanyQuotation $quotation)
    {
        Gate::authorize('update', $quotation);

        try {
            $result = $this->workspaceService->sendQuotation($quotation, [], $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['quotation' => $e->getMessage()]);
        }

        return back()->with('success', $result['message']);
    }

    /**
     * Send the client the link again, by both channels.
     *
     * Only while the quotation is out with the client: a draft has not been
     * sent, and one that was approved, rejected or has expired is no longer
     * something to chase.
     */
    public function resend(Request $request, CompanyQuotation $quotation)
    {
        Gate::authorize('update', $quotation);

        if (! in_array($quotation->status, [QuotationStatus::Sent, QuotationStatus::Negotiation], true)) {
            return back()->withErrors(['quotation' => 'Only a quotation that is out with the client can be sent again.']);
        }

        $delivery = $this->workspaceService->deliverQuotation($quotation, $request->user(), resend: true);

        return back()->with('success', 'Quotation re-sent. '.collect($delivery)->only(['whatsapp', 'email'])
            ->map(fn ($outcome, $channel) => ucfirst($channel).': '.$outcome['status'].($outcome['detail'] ? " ({$outcome['detail']})" : ''))
            ->implode('. ').'.');
    }

    /**
     * Record money received against a quotation.
     *
     * Only against an approved one. A proposal nobody has signed off is not
     * something a customer owes, so booking money against it would put revenue
     * in the ledger for terms that were never agreed.
     *
     * The invoice is not raised here. It follows from settlement — see
     * {@see CommercialLedgerService::generateInvoice()} — so a
     * part payment leaves the quotation open and an overpayment raises nothing
     * at all until a person has looked at it.
     */
    public function storePayment(Request $request, CompanyQuotation $quotation)
    {
        Gate::authorize('recordPayment', $quotation);

        $status = $quotation->status instanceof QuotationStatus
            ? $quotation->status->value
            : (string) $quotation->status;

        if ($status !== QuotationStatus::Approved->value) {
            return back()->withErrors([
                'payment' => 'Money can only be recorded against an approved quotation.',
            ]);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'gateway' => 'required|string|max:60',
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)->except(PaymentMethod::Advance)],
            'transaction_id' => 'nullable|string|max:120',
            'payment_date' => 'nullable|date|before_or_equal:today',
            'status' => 'required|string|in:pending,successful,failed',
            'idempotency_key' => 'nullable|string|max:64',
        ]);

        try {
            app(PaymentRecorder::class)->record($quotation, [
                'amount' => $validated['amount'],
                'transaction_id' => $validated['transaction_id'] ?? null,
                'gateway' => $validated['gateway'],
                'payment_method' => $validated['payment_method'] ?? null,
                'payment_date' => $validated['payment_date'] ?? null,
                'status' => $validated['status'],
            ], $request->user(), $validated['idempotency_key'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['amount' => $e->getMessage()]);
        }

        $reconciliation = app(CommercialLedgerService::class)->reconcile($quotation->fresh());

        return back()->with('success', match ($reconciliation['state']) {
            CommercialLedgerService::PAID => 'Payment recorded. The quotation is settled and its invoice has been raised.',
            CommercialLedgerService::OVERPAID => 'Payment recorded, but more has now been received than this quotation asks for. No invoice was raised.',
            CommercialLedgerService::PARTIALLY_PAID => 'Payment recorded. ₹'.number_format($reconciliation['balance']).' still outstanding.',
            default => 'Payment recorded.',
        });
    }

    /**
     * Raise a payment link for what is still owed, so the customer can pay online.
     *
     * Takes the same authority as recording a payment by hand — it is the same
     * act, with the gateway as the cashier. The link becomes a pending payment
     * and the provider's callback settles it; nothing is booked from here.
     */
    public function paymentLink(Request $request, CompanyQuotation $quotation, OnlinePaymentService $online)
    {
        Gate::authorize('recordPayment', $quotation);

        try {
            $payment = $online->createLink($quotation, $request->user());
        } catch (InvalidArgumentException|GatewayException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        return back()->with('success', 'Payment link ready: '.$payment->metadata['link_url']);
    }

    /**
     * Set the headline discount.
     *
     * Gated on `manage-quotations` through the policy's `update` — pricing a
     * deal is authoring work. Approving the result is a separate authority, and
     * changing the number here revokes any approval that already stood.
     */
    public function discount(Request $request, CompanyQuotation $quotation)
    {
        Gate::authorize('update', $quotation);

        $validated = $request->validate([
            'discount_type' => ['required', Rule::in(['percentage', 'fixed'])],
            'discount_value' => 'required|numeric|min:0',
        ]);

        try {
            $result = $this->workspaceService->setQuotationDiscount(
                $quotation,
                $validated['discount_type'],
                (float) $validated['discount_value'],
                $request->user(),
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['discount' => $e->getMessage()]);
        }

        return back()->with('success', $result['approval_revoked']
            ? 'Discount updated. This quotation needs approving again.'
            : ($result['requires_approval'] ? 'Discount updated. It needs management approval before it can be sent.' : 'Discount updated.'));
    }

    /**
     * Approve proposal in CRM console.
     */
    public function approve(Request $request, CompanyQuotation $quotation)
    {
        // Approval is a management authority, not an editing one: a rep who can
        // update a quotation must not be able to clear their own discount.
        Gate::authorize('crm.quotations.approve');
        Gate::authorize('update', $quotation);

        $validated = $request->validate([
            'notes' => 'nullable|string|max:1000',
        ]);

        try {
            $approved = $this->workspaceService->approveQuotation($quotation, $request->user(), $validated['notes'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['quotation' => $e->getMessage()]);
        }

        return back()->with('success', "Quotation {$approved->quotation_number} marked Approved and lead stage updated.");
    }

    /**
     * Reject proposal with client reason.
     */
    public function reject(Request $request, CompanyQuotation $quotation)
    {
        Gate::authorize('crm.quotations.approve');
        Gate::authorize('update', $quotation);

        $validated = $request->validate([
            'reason' => 'required|string|max:1000',
        ]);

        try {
            $rejected = $this->workspaceService->rejectQuotation($quotation, $validated['reason'], $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['quotation' => $e->getMessage()]);
        }

        return back()->with('success', "Quotation {$rejected->quotation_number} status updated to Rejected.");
    }

    /**
     * Render printable quotation view.
     */
    public function printable(CompanyQuotation $quotation)
    {
        Gate::authorize('view', $quotation);

        return view('crm.quotation_printable', $this->documents->quotation($quotation));
    }

    /**
     * Issue a Proforma Invoice for an approved, not-yet-settled quotation.
     */
    public function issueProforma(Request $request, CompanyQuotation $quotation)
    {
        Gate::authorize('update', $quotation);

        try {
            $quotation = $this->workspaceService->issueProforma($quotation, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['proforma' => $e->getMessage()]);
        }

        return back()->with('success', "Proforma invoice {$quotation->proforma_number} issued.");
    }

    /**
     * Render the printable Proforma Invoice.
     *
     * Shares the quotation printable's own view data and canonical GST
     * fields — a proforma is the same commercial facts, formatted as a
     * request for payment rather than a tax document.
     */
    public function proforma(CompanyQuotation $quotation)
    {
        Gate::authorize('view', $quotation);

        abort_if(! $quotation->proforma_number, 404, 'No proforma invoice has been issued for this quotation yet.');

        return view('crm.proforma_printable', $this->documents->proforma($quotation));
    }

    public function proformaPdf(CompanyQuotation $quotation)
    {
        Gate::authorize('view', $quotation);

        abort_if(! $quotation->proforma_number, 404, 'No proforma invoice has been issued for this quotation yet.');

        return $this->documents->pdf(
            'crm.proforma_printable',
            $this->documents->proforma($quotation),
            $this->documents->filename($quotation->proforma_number, "proforma-{$quotation->id}"),
            "Proforma Invoice {$quotation->proforma_number}",
            (string) $quotation->proforma_number,
        );
    }

    /**
     * Render the printable Tax Invoice.
     *
     * Reads from the `CommercialInvoice` row's own snapshotted GST and money
     * fields — a legal point-in-time record — rather than re-deriving them
     * from the (possibly since-revised) quotation.
     */
    public function taxInvoice(CompanyQuotation $quotation)
    {
        Gate::authorize('view', $quotation);

        $invoice = CommercialInvoice::where('company_quotation_id', $quotation->id)->first();

        abort_if(! $invoice, 404, 'No tax invoice has been raised for this quotation yet.');

        return view('crm.tax_invoice_printable', $this->documents->taxInvoice($invoice));
    }

    public function taxInvoicePdf(CompanyQuotation $quotation)
    {
        Gate::authorize('view', $quotation);

        $invoice = CommercialInvoice::where('company_quotation_id', $quotation->id)->first();

        abort_if(! $invoice, 404, 'No tax invoice has been raised for this quotation yet.');

        return $this->documents->pdf(
            'crm.tax_invoice_printable',
            $this->documents->taxInvoice($invoice),
            $this->documents->filename($invoice->invoice_number, "invoice-{$invoice->id}"),
            "Tax Invoice {$invoice->invoice_number}",
            (string) $invoice->invoice_number,
        );
    }

    /**
     * Render the printable Receipt for one settled payment.
     *
     * Payments are scoped to the quotation in the route so a receipt can
     * never be requested by an id belonging to a different quotation.
     */
    public function receipt(CompanyQuotation $quotation, Payment $payment)
    {
        Gate::authorize('view', $quotation);
        abort_unless($payment->company_quotation_id === $quotation->id, 404);

        abort_unless($payment->status === 'successful', 404, 'This payment was voided, so it has no receipt.');

        $data = $this->documents->receipt($quotation, $payment);

        abort_if(! $data['ledgerEntry']?->receipt_number, 404, 'No receipt has been generated for this payment.');

        return view('crm.receipt_printable', $data);
    }

    public function receiptPdf(CompanyQuotation $quotation, Payment $payment)
    {
        Gate::authorize('view', $quotation);
        abort_unless($payment->company_quotation_id === $quotation->id, 404);

        abort_unless($payment->status === 'successful', 404, 'This payment was voided, so it has no receipt.');

        $data = $this->documents->receipt($quotation, $payment);

        abort_if(! $data['ledgerEntry']?->receipt_number, 404, 'No receipt has been generated for this payment.');

        return $this->documents->pdf(
            'crm.receipt_printable',
            $data,
            $this->documents->filename($data['ledgerEntry']->receipt_number, "receipt-{$payment->id}"),
            "Receipt {$data['ledgerEntry']->receipt_number}",
            (string) $data['ledgerEntry']->receipt_number,
        );
    }

    /**
     * Destroy draft quotation.
     */
    public function destroy(CompanyQuotation $quotation)
    {
        Gate::authorize('delete', $quotation);

        /*
         * Money taken against a quotation (even money later voided) is a financial record: its payments,
         * ledger rows and invoice all point here, so deleting it would orphan them. Void the payment
         * and supersede the quotation instead.
         */
        if (Payment::query()->where('company_quotation_id', $quotation->id)->exists()
            || CommercialInvoice::query()->where('company_quotation_id', $quotation->id)->exists()) {
            return back()->withErrors(['quotation' => 'This quotation has payments or an invoice on record, so it cannot be deleted. Mark it superseded or cancelled instead.']);
        }

        $quotation->items()->delete();
        $quotation->delete();

        return back()->with('success', 'Quotation deleted successfully.');
    }
}
