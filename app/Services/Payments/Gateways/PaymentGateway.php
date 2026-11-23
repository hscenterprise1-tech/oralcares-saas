<?php

namespace App\Services\Payments\Gateways;

/**
 * What the application needs from an online payment provider, and nothing
 * provider-specific: a link a customer can pay through, and a way to trust and
 * read the provider's callback.
 */
interface PaymentGateway
{
    /** The name stored on the payment row, e.g. `razorpay`. */
    public function name(): string;

    /** Whether keys are present. A gateway that is not configured creates nothing. */
    public function isConfigured(): bool;

    /**
     * Ask the provider for a payable link.
     *
     * @param  array{name?: string|null, email?: string|null, phone?: string|null}  $customer
     *
     * @throws GatewayException When the provider refuses or cannot be reached.
     */
    public function createPaymentLink(float $amount, string $reference, string $description, array $customer, int $validDays): PaymentLinkResult;

    /**
     * Whether the callback really came from the provider.
     *
     * Fails closed: no secret configured means no callback is trusted.
     */
    public function verifyWebhook(string $payload, ?string $signature): bool;

    /**
     * Read a verified callback. Null for an event this application does not act on.
     *
     * @param  array<string, mixed>  $payload
     */
    public function parseWebhook(array $payload): ?GatewayEvent;
}
