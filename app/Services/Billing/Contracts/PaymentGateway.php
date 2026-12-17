<?php

namespace App\Services\Billing\Contracts;

use App\Models\Invoice;
use App\Services\Billing\Checkout\CheckoutCart;
use App\Services\Billing\Checkout\GatewaySession;

interface PaymentGateway
{
    public function createCheckout(CheckoutCart $cart, Invoice $invoice): GatewaySession;
}
