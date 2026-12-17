<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Services\Billing\Checkout\CartLine;
use App\Services\Billing\Checkout\CheckoutCart;
use App\Services\Billing\Checkout\GatewaySession;
use App\Services\Billing\Contracts\PaymentGateway;
use Stripe\StripeClient;

class StripeGateway implements PaymentGateway
{
    private const SESSION_LIFETIME_MINUTES = 60;

    public function __construct(private StripeClient $stripe) {}

    public function createCheckout(CheckoutCart $cart, Invoice $invoice): GatewaySession
    {
        $frontend = rtrim(config('app.frontend_url'), '/');
        $query = http_build_query(['invoice_number' => $invoice->invoice_number, 'payment_type' => $cart->dataType]);

        $session = $this->stripe->checkout->sessions->create([
            'mode' => 'payment',
            'line_items' => $this->lineItems($cart, $invoice),
            'client_reference_id' => $invoice->invoice_number,
            'metadata' => ['invoice_number' => $invoice->invoice_number],
            'payment_intent_data' => ['metadata' => ['invoice_number' => $invoice->invoice_number]],
            'success_url' => "{$frontend}/successpayment?{$query}&session_id={CHECKOUT_SESSION_ID}",
            'cancel_url' => "{$frontend}/paymentfailed?{$query}",
            'expires_at' => now()->addMinutes(self::SESSION_LIFETIME_MINUTES)->timestamp,
        ], ['idempotency_key' => "checkout-{$invoice->invoice_number}"]);

        return new GatewaySession($session->id, $session->url);
    }

    /**
     * A discount is applied to the whole order, so a discounted cart is sent as one line
     * whose amount is exactly what the invoice expects.
     */
    private function lineItems(CheckoutCart $cart, Invoice $invoice): array
    {
        $lines = $cart->discountMinor > 0
            ? [new CartLine("Order {$invoice->invoice_number}", $cart->totalMinor(), 1)]
            : $cart->lines;

        return array_map(fn (CartLine $line) => [
            'quantity' => $line->quantity,
            'price_data' => [
                'currency' => $cart->currency,
                'unit_amount' => $line->unitMinor,
                'product_data' => ['name' => mb_substr($line->name, 0, 250)],
            ],
        ], $lines);
    }
}
