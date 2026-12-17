<?php

namespace App\Services\Billing\Checkout;

final class GatewaySession
{
    public function __construct(
        public readonly string $id,
        public readonly string $url,
    ) {}
}
