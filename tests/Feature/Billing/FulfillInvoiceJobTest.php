<?php

use App\Jobs\Billing\FulfillInvoiceJob;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\OwnedCard;
use App\Models\Promoter;
use App\Models\PromoterRatio;
use App\Models\PromotionActivity;
use App\Models\ProvisionalData;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;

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
        ->and($invoice->payment_date)->not->toBeNull()
        ->and(Appointment::count())->toBe(1)
        ->and(Wallet::where('user_id', $organization->id)->where('account_type', 'organization')->value('pending_balance'))->toEqual(7)
        ->and($organization->number_of_reservations)->toBe(1);
});

it('delivers nothing and asks for a review when the payment does not match the invoice', function (int $amount, string $currency) {
    $invoice = paidBooking();

    (new FulfillInvoiceJob('inv-1', $amount, $currency))->handle();

    expect($invoice->refresh()->status)->toBe('needs_review')
        ->and($invoice->payment_date)->not->toBeNull()
        ->and(Appointment::count())->toBe(0);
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

it('records what the buyer paid and what the organization earned when a discount applied', function () {
    $invoice = paidBooking();
    $invoice->update(['total_invoice' => '6.300', 'amount_minor' => 6300]);

    (new FulfillInvoiceJob('inv-1', 6300, 'omr'))->handle();

    expect(Transaction::where('direction', 'out')->value('amount'))->toEqual(6.3)
        ->and(Transaction::where('direction', 'in')->value('amount'))->toEqual(7);
});

it('delivers a card bought with a referral code and pays the promoter', function () {
    PromoterRatio::forceCreate(['id' => 1, 'purchase_ratio' => 2.5]);
    $buyer = User::factory()->create();
    $promoter = User::factory()->create();
    Promoter::forceCreate(['promoter_id' => $promoter->id, 'promoter_type' => 'user', 'referral_code' => 'SAVE10', 'status' => 'active']);
    $activity = PromotionActivity::create([
        'promoter_id' => $promoter->id, 'promoter_type' => 'user', 'activity_type' => 'purchase',
        'ref_code' => 'SAVE10', 'commission_amount' => 0, 'is_active' => false,
    ]);
    $categoryId = DB::table('card_categories')->insertGetId([
        'title_en' => 'Gold', 'title_ar' => 'ذهبي', 'bg_color' => '#000', 'icon_name' => 'star', 'image' => 'x.png',
    ]);
    $cardId = DB::table('cards')->insertGetId([
        'title' => 'Gold card', 'description' => 'd', 'price_before_discount' => 20, 'price' => 20,
        'duration' => '12 months', 'image' => 'x.png', 'active' => true, 'category_id' => $categoryId,
    ]);
    $invoice = Invoice::forceCreate([
        'invoice_number' => 'inv-2', 'total_invoice' => '18.000', 'amount_minor' => 18000, 'currency' => 'OMR',
        'invoice_type' => 'cards', 'owner_id' => $buyer->id, 'owner_type' => 'user', 'status' => 'pending', 'payment_method' => 'stripe',
    ]);
    ProvisionalData::forceCreate([
        'uniqueId' => 'provisional_2', 'payment_id' => 'inv-2', 'expire_at' => now()->addHour(),
        'metadata' => json_encode(['activity_id' => $activity->id, 'items' => [['id' => $cardId, 'quantity' => 1, 'duration' => '12 months']]]),
    ]);

    (new FulfillInvoiceJob('inv-2', 18000, 'omr'))->handle();

    expect($invoice->refresh()->status)->toBe('paid')
        ->and(OwnedCard::where('owner_id', $buyer->id)->count())->toBe(1)
        ->and($activity->refresh()->commission_amount)->toEqual(2.5)
        ->and($activity->is_active)->toBeTruthy();
});
