<?php

use App\Jobs\Billing\FulfillInvoiceJob;
use App\Models\Invoice;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config(['services.stripe.webhook_secret' => 'whsec_test']);
    Queue::fake();
});

/**
 * Post an event the way Stripe does, signed with the webhook secret.
 */
function postStripeEvent(array $event, string $secret = 'whsec_test')
{
    $payload = json_encode($event);
    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

    return test()->call('POST', '/api/stripe/webhook', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        'CONTENT_TYPE' => 'application/json',
    ], $payload);
}

function checkoutEvent(string $type, string $paymentStatus = 'paid', string $id = 'evt_1'): array
{
    return [
        'id' => $id, 'object' => 'event', 'type' => $type,
        'data' => ['object' => [
            'id' => 'cs_test_123', 'object' => 'checkout.session', 'payment_status' => $paymentStatus,
            'amount_total' => 25000, 'currency' => 'omr', 'metadata' => ['invoice_number' => 'inv-1'],
        ]],
    ];
}

it('rejects an event that Stripe did not sign', function () {
    postStripeEvent(checkoutEvent('checkout.session.completed'), secret: 'whsec_wrong')->assertStatus(400);

    Queue::assertNothingPushed();
});

it('fulfills a paid checkout once, even when Stripe delivers the event twice', function () {
    postStripeEvent(checkoutEvent('checkout.session.completed'))->assertOk();
    postStripeEvent(checkoutEvent('checkout.session.completed'))->assertOk();

    Queue::assertPushed(FulfillInvoiceJob::class, 1);
    Queue::assertPushed(fn (FulfillInvoiceJob $job) => $job->invoiceNumber === 'inv-1' && $job->amountPaid === 25000 && $job->currency === 'omr');
});

it('fulfills a checkout only once its money has arrived', function (string $type, string $paymentStatus, int $jobs) {
    postStripeEvent(checkoutEvent($type, $paymentStatus))->assertOk();

    Queue::assertPushed(FulfillInvoiceJob::class, $jobs);
})->with([
    'card paid at checkout' => ['checkout.session.completed', 'paid', 1],
    'delayed method still pending' => ['checkout.session.completed', 'unpaid', 0],
    'delayed method succeeded later' => ['checkout.session.async_payment_succeeded', 'paid', 1],
]);

it('cancels a pending invoice when its checkout expires', function () {
    Invoice::forceCreate([
        'invoice_number' => 'inv-1', 'total_invoice' => '25.00', 'amount_minor' => 25000, 'invoice_type' => 'cards',
        'owner_id' => 1, 'owner_type' => 'user', 'status' => 'pending',
    ]);

    postStripeEvent(checkoutEvent('checkout.session.expired', 'unpaid'))->assertOk();

    expect(Invoice::sole()->status)->toBe('canceled');
});
