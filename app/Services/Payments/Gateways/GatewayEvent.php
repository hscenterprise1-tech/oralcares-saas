<?php

namespace App\Services\Payments\Gateways;

/**
 * A provider callback, reduced to what acting on it needs.
 */
final class GatewayEvent
{
    public function __construct(
        /** The payment link the money was paid through. */
        public readonly string $linkId,
        /** The provider's own payment id, kept as the transaction reference. */
        public readonly string $paymentId,
        /** What was actually paid, in rupees. */
        public readonly float $amount,
        public readonly ?string $method,
    ) {}
}
