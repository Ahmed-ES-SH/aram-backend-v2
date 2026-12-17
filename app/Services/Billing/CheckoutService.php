<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Organization;
use App\Models\ProvisionalData;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Billing\Checkout\CartBuilder;
use App\Services\Billing\Checkout\CheckoutCart;
use App\Services\Billing\Contracts\PaymentGateway;
use App\Services\Marketing\PromotionService;
use App\Support\Auth\AccountAccess;
use App\Support\Billing\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Starts a payment: prices the cart, records a pending invoice, and opens a gateway session.
 * Nothing is fulfilled here; the gateway's webhook does that once the payment is confirmed.
 */
class CheckoutService
{
    private const PENDING_MINUTES = 60;

    public function __construct(
        private CartBuilder $cartBuilder,
        private PaymentGateway $gateway,
        private PromotionService $promotionService,
        private PendingOrderFileStore $fileStore,
    ) {}

    /**
     * @return array{invoice_number: string, url: string}
     */
    public function start(array $input, User|Organization $payer): array
    {
        $cart = $this->cartBuilder->build($input, $payer);

        if ($cart->totalMinor() === 0) {
            throw ValidationException::withMessages(['data_type' => 'There is nothing to pay for.']);
        }

        $invoice = DB::transaction(fn () => $this->recordPendingPurchase($cart, $input, $payer));

        try {
            $session = $this->gateway->createCheckout($cart, $invoice);
        } catch (Throwable $e) {
            $invoice->update(['status' => 'canceled']);

            throw $e;
        }

        $invoice->update(['gateway_session_id' => $session->id]);

        return ['invoice_number' => $invoice->invoice_number, 'url' => $session->url];
    }

    private function recordPendingPurchase(CheckoutCart $cart, array $input, User|Organization $payer): Invoice
    {
        $invoice = $this->createInvoice($cart, $payer);

        $orderId = $cart->existingOrderId ?? $this->createServiceOrder($cart, $invoice, $input['files'] ?? []);
        $provisional = $this->createProvisionalData($cart, $invoice, $orderId, $input);

        if ($cart->refCode) {
            $this->promotionService->recordPurchase($cart->refCode, $provisional, $payer, $input);
        }

        return $invoice;
    }

    private function createInvoice(CheckoutCart $cart, User|Organization $payer): Invoice
    {
        $discounted = $cart->discountMinor > 0;

        return Invoice::create([
            'invoice_number' => (string) Str::uuid(),
            'total_invoice' => Money::toMajor($cart->totalMinor(), $cart->currency),
            'amount_minor' => $cart->totalMinor(),
            'before_discount' => $discounted ? Money::toMajor($cart->subtotalMinor(), $cart->currency) : null,
            'discount' => $discounted ? Money::toMajor($cart->discountMinor, $cart->currency) : null,
            'invoice_type' => $cart->dataType,
            'owner_id' => $payer->id,
            'owner_type' => AccountAccess::type($payer),
            'status' => 'pending',
            'currency' => strtoupper($cart->currency),
            'payment_method' => 'stripe',
            'ref_code' => $cart->refCode,
        ]);
    }

    private function createServiceOrder(CheckoutCart $cart, Invoice $invoice, array $files): ?int
    {
        if ($cart->newServiceOrder === null) {
            return null;
        }

        $order = ServiceOrder::create([...$cart->newServiceOrder, 'invoice_id' => $invoice->id]);

        if ($files) {
            $this->fileStore->store($files, $order->id);
        }

        return $order->id;
    }

    private function createProvisionalData(CheckoutCart $cart, Invoice $invoice, ?int $orderId, array $input): ProvisionalData
    {
        return ProvisionalData::create([
            'uniqueId' => uniqid('provisional_data_'),
            // The webhook only knows the invoice, so it finds this row by invoice number.
            'payment_id' => $invoice->invoice_number,
            'ref_code' => $cart->refCode,
            'expire_at' => now()->addMinutes(self::PENDING_MINUTES),
            'service_order_id' => $orderId,
            'metadata' => json_encode([
                'data_type' => $cart->dataType,
                'items' => $cart->items,
                'country' => $input['country'] ?? null,
                'device_type' => $input['device_type'] ?? null,
                'total_invoice' => $invoice->total_invoice,
                'before_discount' => $invoice->before_discount,
                'discount' => $invoice->discount,
                'invoice_id' => $invoice->invoice_number,
                'service_order_id' => $orderId,
            ]),
        ]);
    }
}
