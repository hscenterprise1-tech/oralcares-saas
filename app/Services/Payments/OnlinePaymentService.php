<?php

namespace App\Services\Payments;

use App\Models\CompanyQuotation;
use App\Models\Payment;
use App\Models\User;
use App\PaymentMethod;
use App\QuotationStatus;
use App\Services\CommercialLedgerService;
use App\Services\Payments\Gateways\GatewayEvent;
use App\Services\Payments\Gateways\GatewayException;
use App\Services\Payments\Gateways\PaymentGateway;
use App\Services\Payments\Gateways\RazorpayGateway;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Collecting what a customer owes through the payment gateway.
 *
 * The gateway does not get a ledger of its own. A payment link becomes an
 * ordinary `Payment` row, `pending`; when the provider calls back, that same row
 * turns `successful` and the existing observer books it into the ledger and
 * raises the tax invoice once the quotation is settled. Manual and online money
 * therefore travel the same road and reconcile the same way.
 *
 * Every callback is treated as something that may arrive twice, late or out of
 * order: it is matched on the provider's link id, locked, and only acted on
 * while the row is still pending.
 */
class OnlinePaymentService
{
    public function __construct(protected CommercialLedgerService $ledger) {}

    /** The configured gateway, or null when online collection is off. */
    public function gateway(): ?PaymentGateway
    {
        return match (config('payment_gateway.driver')) {
            'razorpay' => app(RazorpayGateway::class),
            default => null,
        };
    }

    public function isAvailable(): bool
    {
        return $this->gateway()?->isConfigured() ?? false;
    }

    /**
     * What the quotation page needs to know: whether to offer the button, and a
     * link that has already been created and is still waiting to be paid.
     *
     * @return array{enabled: bool, pendingLink: string|null}
     */
    public function stateFor(CompanyQuotation $quotation): array
    {
        return [
            'enabled' => $this->isAvailable(),
            'pendingLink' => $this->livePendingLink($quotation)?->metadata['link_url'] ?? null,
        ];
    }

    /**
     * {@see self::stateFor()} for a whole list, in one query rather than one per row.
     *
     * A list of two hundred quotations asked the payments table two hundred times. The answer for each is the same one
     * `livePendingLink()` gives — the newest pending link that has not expired — only chosen from a single read.
     *
     * @param  Collection<int, CompanyQuotation>  $quotations
     * @return array<int, array{enabled: bool, pendingLink: string|null}> Keyed by quotation id.
     */
    public function statesFor(Collection $quotations): array
    {
        $enabled = $this->isAvailable();

        $links = $quotations->isEmpty()
            ? collect()
            : Payment::query()
                ->whereIn('company_quotation_id', $quotations->pluck('id'))
                ->where('status', 'pending')
                ->whereNotNull('metadata->link_url')
                ->orderByDesc('id')
                ->get()
                ->filter(fn (Payment $payment) => now()->lt($payment->metadata['link_expires_at'] ?? now()->subSecond()))
                ->unique('company_quotation_id')
                ->keyBy('company_quotation_id');

        return $quotations->mapWithKeys(fn (CompanyQuotation $quotation) => [
            $quotation->id => [
                'enabled' => $enabled,
                'pendingLink' => $links->get($quotation->id)?->metadata['link_url'] ?? null,
            ],
        ])->all();
    }

    /**
     * A payable link for what is still owed on an approved quotation.
     *
     * Asking twice returns the link that already exists rather than creating a
     * second one, so a double click cannot leave two ways to pay the same bill.
     *
     * @throws InvalidArgumentException When there is nothing to collect.
     * @throws GatewayException When the provider refuses.
     */
    public function createLink(CompanyQuotation $quotation, User $by): Payment
    {
        $gateway = $this->gateway();

        if (! $gateway || ! $gateway->isConfigured()) {
            throw new InvalidArgumentException('Online payment is not set up yet.');
        }

        if (($quotation->status instanceof QuotationStatus ? $quotation->status->value : (string) $quotation->status) !== QuotationStatus::Approved->value) {
            throw new InvalidArgumentException('A payment link can only be raised against an approved quotation.');
        }

        return DB::transaction(function () use ($quotation, $by, $gateway) {
            CompanyQuotation::query()->lockForUpdate()->findOrFail($quotation->id);

            if ($existing = $this->livePendingLink($quotation)) {
                return $existing;
            }

            $balance = $this->ledger->reconcile($quotation->fresh())['balance'];

            if ($balance <= 0) {
                throw new InvalidArgumentException('Nothing is owed on this quotation.');
            }

            $lead = $quotation->lead;
            $days = (int) config('payment_gateway.link_valid_days', 7);

            $link = $gateway->createPaymentLink(
                $balance,
                (string) $quotation->quotation_number,
                "OralCares {$quotation->quotation_number}",
                ['name' => $lead?->contact_name ?? $lead?->company_name, 'email' => $lead?->email, 'phone' => $lead?->phone],
                $days,
            );

            return Payment::create([
                'lead_id' => $quotation->lead_id,
                'company_quotation_id' => $quotation->id,
                'amount' => $balance,
                'currency' => 'INR',
                'gateway' => $gateway->name(),
                'payment_method' => PaymentMethod::Gateway->value,
                'transaction_id' => $link->id,
                'status' => 'pending',
                'metadata' => [
                    'link_id' => $link->id,
                    'link_url' => $link->url,
                    'link_expires_at' => now()->addDays($days)->toIso8601String(),
                ],
                'recorded_by' => $by->id,
            ]);
        });
    }

    /**
     * Act on a verified callback.
     *
     * @return 'settled'|'duplicate'|'unknown'
     */
    public function settle(PaymentGateway $gateway, GatewayEvent $event): string
    {
        return DB::transaction(function () use ($gateway, $event) {
            $payment = Payment::query()
                ->where('gateway', $gateway->name())
                ->where('metadata->link_id', $event->linkId)
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                /* Acknowledged, not retried: a link this system never made is not ours to settle. */
                Log::warning('Payment callback for an unknown link', ['gateway' => $gateway->name(), 'link' => $event->linkId]);

                return 'unknown';
            }

            if ($payment->status === 'successful') {
                return 'duplicate';
            }

            $metadata = $payment->metadata ?? [];

            if (abs((float) $payment->amount - $event->amount) > 0.01) {
                /* Book what was actually paid, and keep what was asked for beside it. */
                $metadata['amount_requested'] = (float) $payment->amount;
            }

            $metadata['gateway_payment_id'] = $event->paymentId;

            $payment->update([
                'status' => 'successful',
                'amount' => $event->amount,
                'transaction_id' => $event->paymentId,
                'payment_method' => $this->methodFor($event->method),
                'payment_date' => now()->toDateString(),
                'metadata' => $metadata,
            ]);

            return 'settled';
        });
    }

    private function livePendingLink(CompanyQuotation $quotation): ?Payment
    {
        return Payment::query()
            ->where('company_quotation_id', $quotation->id)
            ->where('status', 'pending')
            ->whereNotNull('metadata->link_url')
            ->latest('id')
            ->get()
            ->first(fn (Payment $payment) => now()->lt($payment->metadata['link_expires_at'] ?? now()->subSecond()));
    }

    private function methodFor(?string $method): string
    {
        return match ($method) {
            'upi' => PaymentMethod::Upi->value,
            'card' => PaymentMethod::Card->value,
            'netbanking', 'bank_transfer' => PaymentMethod::BankTransfer->value,
            default => PaymentMethod::Gateway->value,
        };
    }
}
