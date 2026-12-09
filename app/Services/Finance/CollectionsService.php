<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyQuotation;
use App\Models\Payment;
use App\Models\SubscriptionOrder;
use App\Models\User;
use App\PaymentMethod;
use App\QuotationStatus;
use App\Services\CustomerSuccess\SubscriptionOrderService;
use App\SubscriptionOrderStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Money the company is owed: every agreed bill not yet paid in full, whether it
 * is a first sale, a renewal, an upgrade or an add-on — and the one way to
 * record that it came in.
 */
class CollectionsService
{
    public const PER_PAGE = 24;

    public function __construct(protected SubscriptionOrderService $orders) {}

    /**
     * @return array{rows: list<array<string, mixed>>, paginator: array<string, mixed>, totals: array{count: int, amount: float, late: int, late_amount: float}}
     */
    public function due(?User $user, ?string $search = null): array
    {
        $page = $this->owed()
            ->when($search, fn (Builder $query) => $query->whereHas('lead', fn (Builder $lead) => $lead->withoutGlobalScopes()->where('company_name', 'like', "%{$search}%")))
            ->with(['lead' => fn ($query) => $query->withoutGlobalScopes()->select('id', 'company_name', 'customer_organization_id')])
            /* Longest waiting first: a bill past its date is the one to chase. */
            ->orderByRaw('valid_until IS NULL')
            ->orderBy('valid_until')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $ids = $page->getCollection()->pluck('id');
        $received = Payment::query()->whereIn('company_quotation_id', $ids)->where('status', 'successful')
            ->groupBy('company_quotation_id')->selectRaw('company_quotation_id, SUM(amount) AS received')->pluck('received', 'company_quotation_id');
        $orders = SubscriptionOrder::query()->whereIn('company_quotation_id', $ids)->open()->get();
        $titles = collect($this->orders->summaries($orders, $user))->keyBy('id');
        $byQuotation = $orders->keyBy('company_quotation_id');

        return [
            'rows' => $page->getCollection()->map(function (CompanyQuotation $quotation) use ($received, $byQuotation, $titles, $user) {
                $order = $byQuotation->get($quotation->id);
                $paid = (float) ($received[$quotation->id] ?? 0);

                return [
                    'id' => $quotation->id,
                    'number' => $quotation->quotation_number,
                    'customer' => $quotation->lead?->company_name ?? 'Not named',
                    'customer_id' => $quotation->lead?->customer_organization_id,
                    'lead_id' => $quotation->lead_id,
                    'what' => $order ? $titles[$order->id]['title'] : 'New sale',
                    'kind' => $order?->type->value ?? 'sale',
                    'total' => (float) $quotation->grand_total,
                    'received' => $paid,
                    'balance' => round((float) $quotation->grand_total - $paid, 2),
                    'due_on' => $quotation->valid_until?->format('d M Y'),
                    'is_late' => $quotation->valid_until !== null && $quotation->valid_until->endOfDay()->isPast(),
                    'can_pay' => (bool) $user?->can('recordPayment', $quotation),
                ];
            })->values()->all(),
            'paginator' => [
                'links' => $page->linkCollection(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'total' => $page->total(),
            ],
            'totals' => $this->totals(),
        ];
    }

    /**
     * Money received against a bill. A renewal, upgrade or add-on starts by
     * itself once its bill is paid in full.
     */
    public function receive(CompanyQuotation $quotation, float $amount, string $method, ?string $reference, ?User $actor, ?string $idempotencyKey = null): Payment
    {
        $recorder = app(PaymentRecorder::class);

        if ($repeat = $recorder->alreadyRecorded($quotation, $idempotencyKey)) {
            return $repeat;
        }

        if (! $this->owed()->whereKey($quotation->id)->exists()) {
            throw new InvalidArgumentException('Nothing is owed on this bill.');
        }

        $order = SubscriptionOrder::query()->where('company_quotation_id', $quotation->id)->where('status', SubscriptionOrderStatus::AwaitingPayment)->first();

        if ($order) {
            return $this->orders->pay($order, $amount, $method, $reference, $actor, $idempotencyKey);
        }

        return $recorder->record($quotation, [
            'amount' => $amount,
            'gateway' => $method,
            'payment_method' => PaymentMethod::tryFrom($method),
            'transaction_id' => $reference,
            'payment_date' => now()->toDateString(),
        ], $actor, $idempotencyKey);
    }

    /**
     * Everything owed to the company, one entry per debt. The Dashboard, Finance,
     * Reports and the Payments page all add up this list, so they cannot differ.
     *
     * Two kinds: an agreed bill not yet paid in full (less what has come in), and
     * an unpaid invoice that no such bill stands behind.
     *
     * @return Collection<int, array{amount: float, due_on: ?CarbonInterface, raised_at: ?CarbonInterface}>
     */
    public function outstanding(): Collection
    {
        $bills = $this->owed()->get(['company_quotations.id', 'grand_total', 'valid_until', 'created_at']);

        $received = Payment::query()->whereIn('company_quotation_id', $bills->pluck('id'))->where('status', 'successful')
            ->groupBy('company_quotation_id')->selectRaw('company_quotation_id, SUM(amount) AS received')->pluck('received', 'company_quotation_id');

        $fromBills = $bills->toBase()->map(fn (CompanyQuotation $bill) => [
            'amount' => round((float) $bill->grand_total - (float) ($received[$bill->id] ?? 0), 2),
            'due_on' => $bill->valid_until,
            'raised_at' => $bill->created_at,
        ]);

        $fromInvoices = CommercialInvoice::query()
            ->whereNotIn('status', [...CommercialInvoice::NOT_RECEIVABLE, 'draft'])
            ->where(fn (Builder $query) => $query->whereNull('company_quotation_id')
                ->orWhereNotIn('company_quotation_id', $bills->pluck('id')))
            ->withSum('payments as net_paid', CommercialPayment::netExpression())
            ->get()
            ->toBase()
            ->map(fn (CommercialInvoice $invoice) => [
                'amount' => round((float) $invoice->final_amount - (float) $invoice->net_paid, 2),
                'due_on' => $invoice->due_date,
                'raised_at' => $invoice->created_at,
            ]);

        return $fromBills->concat($fromInvoices)->filter(fn (array $debt) => $debt['amount'] > 0.01)->values();
    }

    /**
     * Agreed bills with money still to come: no invoice yet (one is raised the
     * moment a bill is paid in full) or one reopened by a voided payment. A
     * renewal raised overnight is still a draft and is owed all the same.
     *
     * @return Builder<CompanyQuotation>
     */
    protected function owed(): Builder
    {
        $waiting = SubscriptionOrder::query()
            ->where('status', SubscriptionOrderStatus::AwaitingPayment)
            ->whereNotNull('company_quotation_id')
            ->select('company_quotation_id');

        return CompanyQuotation::query()
            ->where(fn (Builder $query) => $query->where('status', QuotationStatus::Approved)->orWhereIn('id', $waiting))
            ->whereNotIn('status', [QuotationStatus::Superseded, QuotationStatus::Rejected, QuotationStatus::Expired])
            ->whereDoesntHave('invoice', fn (Builder $invoice) => $invoice->whereIn('status', CommercialInvoice::NOT_RECEIVABLE))
            /* An overpaid bill owes nothing; it must not subtract from what others owe. */
            ->whereRaw('grand_total - (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.company_quotation_id = company_quotations.id AND p.status = ? AND p.deleted_at IS NULL) > 0.01', ['successful']);
    }

    /**
     * @return array{count: int, amount: float, late: int, late_amount: float}
     */
    protected function totals(): array
    {
        $debts = $this->outstanding();
        $late = $debts->filter(fn (array $debt) => $debt['due_on'] !== null && $debt['due_on']->toDateString() < now()->toDateString());

        return [
            'count' => $debts->count(),
            'amount' => round((float) $debts->sum('amount'), 2),
            'late' => $late->count(),
            'late_amount' => round((float) $late->sum('amount'), 2),
        ];
    }
}
