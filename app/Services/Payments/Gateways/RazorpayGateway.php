<?php

namespace App\Services\Payments\Gateways;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Razorpay Payment Links, over plain HTTP: no SDK, so nothing is added to the
 * dependencies. Amounts cross the wire in paise, as integers.
 */
class RazorpayGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'razorpay';
    }

    public function isConfigured(): bool
    {
        return filled(config('payment_gateway.razorpay.key_id')) && filled(config('payment_gateway.razorpay.key_secret'));
    }

    public function createPaymentLink(float $amount, string $reference, string $description, array $customer, int $validDays): PaymentLinkResult
    {
        if (! $this->isConfigured()) {
            throw new GatewayException('The payment gateway is not configured.');
        }

        $body = [
            'amount' => (int) round($amount * 100),
            'currency' => config('payment_gateway.currency', 'INR'),
            'accept_partial' => false,
            'reference_id' => $reference,
            'description' => $description,
            'expire_by' => now()->addDays(max(1, $validDays))->timestamp,
            'customer' => array_filter([
                'name' => $customer['name'] ?? null,
                'email' => $customer['email'] ?? null,
                'contact' => $customer['phone'] ?? null,
            ]),
            /* The provider messages the customer; the application only asks. */
            'notify' => ['sms' => false, 'email' => false],
        ];

        try {
            $response = Http::withBasicAuth((string) config('payment_gateway.razorpay.key_id'), (string) config('payment_gateway.razorpay.key_secret'))
                ->timeout(15)
                ->acceptJson()
                ->post(rtrim((string) config('payment_gateway.razorpay.base_url'), '/').'/payment_links', $body);
        } catch (ConnectionException $e) {
            throw new GatewayException('The payment gateway could not be reached. Try again in a moment.', previous: $e);
        }

        if ($response->failed() || ! $response->json('id') || ! $response->json('short_url')) {
            throw new GatewayException('The payment gateway refused the request: '.($response->json('error.description') ?? 'no reason given').'.');
        }

        return new PaymentLinkResult((string) $response->json('id'), (string) $response->json('short_url'));
    }

    public function verifyWebhook(string $payload, ?string $signature): bool
    {
        $secret = (string) config('payment_gateway.razorpay.webhook_secret');

        if ($secret === '' || $signature === null || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $payload, $secret), $signature);
    }

    public function parseWebhook(array $payload): ?GatewayEvent
    {
        if (($payload['event'] ?? null) !== 'payment_link.paid') {
            return null;
        }

        $link = $payload['payload']['payment_link']['entity'] ?? [];
        $payment = $payload['payload']['payment']['entity'] ?? [];

        if (empty($link['id']) || empty($payment['id']) || ! isset($payment['amount'])) {
            return null;
        }

        return new GatewayEvent(
            linkId: (string) $link['id'],
            paymentId: (string) $payment['id'],
            amount: round(((int) $payment['amount']) / 100, 2),
            method: isset($payment['method']) ? (string) $payment['method'] : null,
        );
    }
}
