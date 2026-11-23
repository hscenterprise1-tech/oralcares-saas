<?php

namespace App\Services\Payments\Gateways;

final class PaymentLinkResult
{
    public function __construct(
        /** The provider's id for the link; the webhook names the same id. */
        public readonly string $id,
        public readonly string $url,
    ) {}
}
