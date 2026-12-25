<?php

namespace App\Http\Controllers\Company\Finance;

use App\ExpenseStatus;
use App\Http\Controllers\Controller;
use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyExpense;
use App\Models\CompanyQuotation;
use App\Models\CompanyVendor;
use App\Models\Payment;
use App\PaymentMethod;
use App\Services\CommercialLedgerService;
use App\Services\CompanyDocumentService;
use App\Services\Finance\CollectionsService;
use App\Services\Finance\CommercialReversalService;
use App\Services\Finance\ExpenseService;
use App\Services\FinanceWorkspaceService;
use App\Services\People\WorkplaceNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;

/**
 * The vendor's finance desk.
 *
 * **HQ-global by design.** Nothing here is tenant-scoped: this is the company's
 * own position across every customer, which is what a head-office finance desk
 * reads. Per-tenant money lives in Account 360, which scopes on its own.
 *
 * Reading takes the module's `view-*` permissions. Changing an expense takes
 * `manage-expenses`; approving one takes `approve-expenses`. That separation is
 * the point — `POST /company/finance/expenses` used to be gated on
 * `view-expenses` and wrote the row `approved` in the same request.
 */
class FinanceController extends Controller
{
    public function __construct(
        protected FinanceWorkspaceService $workspaceService,
        protected ExpenseService $expenses,
        protected CommercialReversalService $reversals,
        protected CollectionsService $collections,
        protected CompanyDocumentService $documents,
    ) {}

    /**
     * The whole position: money in, money out, what is owed and how late.
     */
    public function overview()
    {
        return Inertia::render(
            'Company/Finance/FinanceOverview',
            $this->workspaceService->getOverviewPayload() + [
                'can' => [
                    'viewExpenses' => Gate::allows('view-expenses'),
                    'viewPayroll' => Gate::allows('view-payroll'),
                    'viewInvoices' => Gate::allows('view-invoices'),
                    'viewRevenue' => Gate::allows('view-revenue'),
                ],
            ],
        );
    }

    /**
     * Display MRR/ARR Revenue Analytics Workspace.
     */
    public function revenue()
    {
        $payload = $this->workspaceService->getRevenuePayload();

        return Inertia::render('Company/Finance/RevenueWorkspace', $payload);
    }

    /**
     * Display Commercial Invoices Workspace.
     */
    public function invoices(Request $request)
    {
        $filters = $request->only(['search', 'status']);
        $payload = $this->workspaceService->getInvoicesPayload($filters);

        return Inertia::render('Company/Finance/InvoicesWorkspace', $payload + [
            'can' => ['reverse' => Gate::allows('manage-refunds')],
            'refundMethods' => CommercialReversalService::REFUND_METHODS,
        ]);
    }

    /**
     * Hand money back against an invoice.
     */
    public function refund(Request $request, CommercialInvoice $invoice)
    {
        Gate::authorize('manage-refunds');

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'method' => ['required', Rule::in(CommercialReversalService::REFUND_METHODS)],
            'reference' => ['nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->reversals->refund($invoice, (float) $validated['amount'], $validated['reason'], $validated['method'], $validated['reference'] ?? null, $request->user());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        return back()->with('success', 'Refund of ₹'.number_format((float) $validated['amount'], 2)." recorded against {$invoice->invoice_number}.");
    }

    /**
     * The tax invoice as a PDF, for the finance desk to send. Only an invoice
     * raised from a sale has a document; one made for a subscription has none.
     */
    public function invoicePdf(CommercialInvoice $invoice)
    {
        Gate::authorize('view-invoices');
        abort_unless($invoice->company_quotation_id, 404);

        return $this->documents->pdf(
            'crm.tax_invoice_printable',
            $this->documents->taxInvoice($invoice),
            $this->documents->filename($invoice->invoice_number, "invoice-{$invoice->id}"),
            "Tax Invoice {$invoice->invoice_number}",
            (string) $invoice->invoice_number,
        );
    }

    /**
     * The printable credit note. The route binds the note to its invoice, so a
     * note can never be requested through another invoice's id.
     */
    public function creditNoteDocument(CommercialInvoice $invoice, CommercialPayment $payment)
    {
        Gate::authorize('view-invoices');
        abort_unless($payment->payment_type === CommercialPayment::TYPE_CREDIT_NOTE && $payment->document_number, 404);

        return view('crm.credit_note_printable', $this->documents->creditNote($invoice, $payment));
    }

    public function creditNotePdf(CommercialInvoice $invoice, CommercialPayment $payment)
    {
        Gate::authorize('view-invoices');
        abort_unless($payment->payment_type === CommercialPayment::TYPE_CREDIT_NOTE && $payment->document_number, 404);

        return $this->documents->pdf(
            'crm.credit_note_printable',
            $this->documents->creditNote($invoice, $payment),
            $this->documents->filename($payment->document_number, "credit-note-{$payment->id}"),
            "Credit Note {$payment->document_number}",
            (string) $payment->document_number,
        );
    }

    /**
     * Issue a credit note against an invoice.
     */
    public function creditNote(Request $request, CommercialInvoice $invoice)
    {
        Gate::authorize('manage-refunds');

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $note = $this->reversals->creditNote($invoice, (float) $validated['amount'], $validated['reason'], $request->user());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        return back()->with('success', "Credit note {$note->document_number} issued against {$invoice->invoice_number}.");
    }

    /**
     * One home for money: what is still to be collected, and what came in.
     */
    public function payments(Request $request)
    {
        $filters = $request->only(['search', 'payment_method', 'month', 'from', 'to']);
        $payload = $this->workspaceService->getPaymentsPayload($filters);
        $due = $this->collections->due($request->user(), $filters['search'] ?? null);

        return Inertia::render('Company/Finance/PaymentsWorkspace', $payload + [
            'due' => $due,
            'can' => ['void' => Gate::allows('manage-refunds')],
            /* Opens on what needs doing; once nothing is owed, on what came in. */
            'view' => in_array($request->input('view'), ['due', 'received'], true)
                ? $request->input('view')
                : ($due['totals']['count'] > 0 && ! $request->hasAny(['payment_method', 'month', 'from', 'to']) ? 'due' : 'received'),
            'methodChoices' => collect(PaymentMethod::cases())
                ->reject(fn (PaymentMethod $method) => in_array($method, [PaymentMethod::Insurance, PaymentMethod::Advance], true))
                ->map(fn (PaymentMethod $method) => ['value' => $method->value, 'label' => $method->label()])
                ->values(),
        ]);
    }

    /**
     * Money received against a bill. A renewal, upgrade or add-on starts by
     * itself once the bill is paid in full.
     */
    public function receivePayment(Request $request, CompanyQuotation $quotation)
    {
        Gate::authorize('recordPayment', $quotation);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'gateway' => ['required', Rule::enum(PaymentMethod::class)->except(PaymentMethod::Advance)],
            'transaction_id' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        try {
            $this->collections->receive($quotation, (float) $validated['amount'], $validated['gateway'], $validated['transaction_id'] ?? null, $request->user(), $validated['idempotency_key'] ?? null);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        $paid = app(CommercialLedgerService::class)->reconcile($quotation->fresh());

        return back()->with('success', $paid['state'] === CommercialLedgerService::PAID
            ? "Payment recorded. {$quotation->quotation_number} is paid in full and its invoice is raised."
            : "Payment recorded against {$quotation->quotation_number}. ₹".number_format(max(0, $paid['balance']), 2).' still to come.');
    }

    /**
     * Take back a payment recorded in error. The record stays, marked void.
     */
    public function voidPayment(Request $request, Payment $payment)
    {
        Gate::authorize('manage-refunds');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->reversals->void($payment, $validated['reason'], $request->user());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }

        return back()->with('success', 'Payment of ₹'.number_format((float) $payment->amount, 2).' voided.');
    }

    /**
     * Display Company Expenses Workspace.
     */
    public function expensesIndex(Request $request)
    {
        $filters = $request->only(['search', 'category', 'status']);

        return Inertia::render(
            'Company/Finance/ExpensesWorkspace',
            $this->workspaceService->getExpensesPayload($filters) + [
                'vendors' => CompanyVendor::where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'can' => [
                    'manage' => Gate::allows('manage-expenses'),
                    'approve' => Gate::allows('approve-expenses'),
                    'self_approve' => $this->expenses->maySelfApprove($request->user()),
                ],
            ],
        );
    }

    /**
     * Submit a claim. It is submitted, not approved.
     */
    public function expensesStore(Request $request)
    {
        Gate::authorize('manage-expenses');

        $validated = $request->validate([
            'description' => 'required|string|max:255',
            'category' => 'required|string|in:software,infrastructure,marketing,office,travel,miscellaneous',
            'amount' => 'required|numeric|min:0.01',
            'expense_date' => 'required|date',
            'notes' => 'nullable|string',
            'vendor_id' => 'nullable|exists:company_vendors,id',
            'tax_amount' => 'nullable|numeric|min:0|lte:amount',
        ]);

        $expense = $this->expenses->submit($validated, $request->user());

        return back()->with('success', $expense->status === ExpenseStatus::Approved
            ? "Expense {$expense->expense_number} approved: it is within what the company approves on its own."
            : "Expense {$expense->expense_number} submitted for approval.");
    }

    /**
     * Move an expense along its workflow.
     */
    public function expensesTransition(Request $request, CompanyExpense $expense)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::enum(ExpenseStatus::class)],
            'payment_reference' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'required_if:status,rejected', 'string', 'max:500'],
        ]);

        $target = ExpenseStatus::from($validated['status']);

        /*
         * Approving is its own authority. Everything else on an expense is
         * `manage-expenses`, so the person who claims one does not
         * automatically get to sign it off.
         */
        Gate::authorize(in_array($target, [ExpenseStatus::Approved, ExpenseStatus::Rejected], true) ? 'approve-expenses' : 'manage-expenses');

        try {
            $this->expenses->transition($expense, $target, $request->user(), $validated);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        if ((int) $expense->submitted_by !== (int) $request->user()->id) {
            app(WorkplaceNotifier::class)->send(
                $expense->submitter,
                'Your expense claim is '.strtolower($target->label()),
                "{$expense->expense_number}: {$expense->description}.".($target === ExpenseStatus::Rejected ? " Reason: {$expense->rejection_reason}" : ''),
                route('company.me.index'),
            );
        }

        return back()->with('success', "Expense {$expense->expense_number} is now {$target->label()}.");
    }

    /*
     * `payrollIndex()` is gone, and with it the last reader of the legacy
     * `company_payrolls` table.
     *
     * It rendered `Company/Finance/PayrollWorkspace`, a page that was deleted
     * once its route was retired — so the method could only ever have thrown.
     * Finance still reports what payroll paid out; it reads
     * `company_payroll_periods` through `payrollRunsPayload()`, which is the
     * live system People writes. The `viewPayroll` flag on the overview stays:
     * it gates the card's link to `/company/people/payroll`, which is the one
     * payroll door.
     *
     * The table and its rows are untouched. Deleting them is not a navigation
     * decision.
     */
}
