<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\CompanyQuotation;
use App\Models\Payment;
use App\Models\SubscriptionOrder;
use App\Models\User;
use App\PaymentMethod;
use App\QuotationStatus;
use App\Services\CustomerSuccess\SubscriptionOrderService;
use App\SubscriptionOrderStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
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
    public function receive(CompanyQuotation $quotation, float $amount, string $method, ?string $reference, ?User $actor): Payment
    {
        if (! $this->owed()->whereKey($quotation->id)->exists()) {
            throw new InvalidArgumentException('Nothing is owed on this bill.');
        }

        $order = SubscriptionOrder::query()->where('company_quotation_id', $quotation->id)->where('status', SubscriptionOrderStatus::AwaitingPayment)->first();

        if ($order) {
            return $this->orders->pay($order, $amount, $method, $reference, $actor);
        }

        return DB::transaction(fn () => Payment::create([
            'lead_id' => $quotation->lead_id,
            'company_quotation_id' => $quotation->id,
            'amount' => $amount,
            'currency' => 'INR',
            'gateway' => $method,
            'payment_method' => PaymentMethod::tryFrom($method),
            'transaction_id' => $reference,
            'payment_date' => now()->toDateString(),
            'status' => 'successful',
            'recorded_by' => $actor?->id,
        ]));
    }

    /**
     * Agreed bills with no invoice yet: the invoice is raised the moment a bill
     * is paid in full, so having none means money is still owed. A renewal
     * raised overnight is still a draft and is owed all the same.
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
            ->whereDoesntHave('invoice');
    }

    /**
     * @return array{count: int, amount: float, late: int, late_amount: float}
     */
    protected function totals(): array
    {
        $paid = '(SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.company_quotation_id = company_quotations.id AND p.status = ?)';
        $today = now()->toDateString();

        $row = $this->owed()
            ->toBase()
            ->selectRaw("COUNT(*) AS bills, COALESCE(SUM(grand_total - {$paid}), 0) AS amount", ['successful'])
            ->selectRaw('SUM(CASE WHEN valid_until < ? THEN 1 ELSE 0 END) AS late', [$today])
            ->selectRaw("COALESCE(SUM(CASE WHEN valid_until < ? THEN grand_total - {$paid} ELSE 0 END), 0) AS late_amount", [$today, 'successful'])
            ->first();

        return [
            'count' => (int) ($row->bills ?? 0),
            'amount' => round((float) ($row->amount ?? 0), 2),
            'late' => (int) ($row->late ?? 0),
            'late_amount' => round((float) ($row->late_amount ?? 0), 2),
        ];
    }
}
