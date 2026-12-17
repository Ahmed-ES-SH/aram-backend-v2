<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Jobs\Billing\FulfillInvoiceJob;
use App\Models\Invoice;
use App\Models\StripeEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Stripe\Checkout\Session;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                (string) config('services.stripe.webhook_secret'),
            );
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return response()->json(['message' => 'Invalid signature'], 400);
        }

        try {
            // One transaction, so a failure leaves no record and Stripe's retry gets handled.
            DB::transaction(function () use ($event) {
                StripeEvent::create(['event_id' => $event->id, 'type' => $event->type]);
                $this->handle($event);
            });
        } catch (UniqueConstraintViolationException) {
            // Stripe retries deliveries; this event was already handled.
        }

        return response()->json(['received' => true]);
    }

    private function handle(Event $event): void
    {
        /** @var Session $session */
        $session = $event->data->object;
        $invoiceNumber = $session->metadata['invoice_number'] ?? null;

        if (! $invoiceNumber) {
            return;
        }

        match ($event->type) {
            // A delayed payment method reports 'unpaid' here and pays later with async_payment_succeeded.
            'checkout.session.completed' => $session->payment_status === 'paid' ? $this->fulfill($session, $invoiceNumber) : null,
            'checkout.session.async_payment_succeeded' => $this->fulfill($session, $invoiceNumber),
            'checkout.session.expired', 'checkout.session.async_payment_failed' => $this->cancel($invoiceNumber),
            default => null,
        };
    }

    private function fulfill(Session $session, string $invoiceNumber): void
    {
        FulfillInvoiceJob::dispatch($invoiceNumber, (int) $session->amount_total, (string) $session->currency);
    }

    private function cancel(string $invoiceNumber): void
    {
        Invoice::where('invoice_number', $invoiceNumber)->where('status', 'pending')->update(['status' => 'canceled']);
    }
}
