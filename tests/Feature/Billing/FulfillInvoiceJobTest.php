<?php

use App\Jobs\Billing\FulfillInvoiceJob;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\ProvisionalData;
use App\Models\User;
use App\Models\Wallet;

function paidBooking(): Invoice
{
    $buyer = User::factory()->create();
    $organization = Organization::factory()->create();
    $invoice = Invoice::forceCreate([
        'invoice_number' => 'inv-1', 'total_invoice' => '7.000', 'amount_minor' => 7000, 'currency' => 'OMR',
        'invoice_type' => 'book', 'owner_id' => $buyer->id, 'owner_type' => 'user', 'status' => 'pending', 'payment_method' => 'stripe',
    ]);
    ProvisionalData::forceCreate([
        'uniqueId' => 'provisional_1', 'payment_id' => 'inv-1', 'expire_at' => now()->addHour(),
        'metadata' => json_encode(['items' => [
            'orgId' => $organization->id, 'userId' => $buyer->id, 'formatDate' => now()->addDay()->setTime(10, 0)->toDateTimeString(),
            'price' => '7.00', 'notes' => null, 'is_paid' => true,
        ]]),
    ]);

    return $invoice;
}

it('books the appointment and marks the invoice paid when the full amount arrives', function () {
    $invoice = paidBooking();

    (new FulfillInvoiceJob('inv-1', 7000, 'omr'))->handle();

    $organization = Organization::firstOrFail();
    expect($invoice->refresh()->status)->toBe('paid')
        ->and(Appointment::count())->toBe(1)
        ->and(Wallet::where('user_id', $organization->id)->where('account_type', 'organization')->value('pending_balance'))->toEqual(7)
        ->and($organization->number_of_reservations)->toBe(1);
});

it('delivers nothing when the amount paid differs from the invoice', function (int $amount, string $currency) {
    $invoice = paidBooking();

    (new FulfillInvoiceJob('inv-1', $amount, $currency))->handle();

    expect($invoice->refresh()->status)->toBe('pending')->and(Appointment::count())->toBe(0);
})->with([
    'one baisa short' => [6990, 'omr'],
    'other currency' => [7000, 'usd'],
]);

it('delivers once when the job runs again for a paid invoice', function () {
    paidBooking();

    (new FulfillInvoiceJob('inv-1', 7000, 'omr'))->handle();
    (new FulfillInvoiceJob('inv-1', 7000, 'omr'))->handle();

    expect(Appointment::count())->toBe(1);
});

it('holds the invoice for a refund instead of double booking a time taken during payment (BILL-1)', function () {
    $invoice = paidBooking();
    $organization = Organization::firstOrFail();
    Appointment::factory()->create([
        'organization_id' => $organization->id,
        'start_time' => now()->addDay()->setTime(10, 0),
        'end_time' => now()->addDay()->setTime(10, 30),
        'status' => 'confirmed',
    ]);

    (new FulfillInvoiceJob('inv-1', 7000, 'omr'))->handle();

    expect($invoice->refresh()->status)->toBe(Invoice::STATUS_REFUND_DUE)
        ->and(Appointment::count())->toBe(1)
        ->and(Wallet::where('user_id', $organization->id)->where('account_type', 'organization')->value('pending_balance'))->toBeNull();
});
