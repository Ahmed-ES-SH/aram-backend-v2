<?php

use App\Jobs\Billing\FulfillInvoiceJob;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\OwnedCard;
use App\Models\Promoter;
use App\Models\PromoterRatio;
use App\Models\PromotionActivity;
use App\Models\ProvisionalData;
use App\Models\ServiceOrder;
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

it('delivers a card bought with a referral code, records the purchase (BILL-103) and pays the promoter', function () {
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

    $purchase = Transaction::sole();
    expect($purchase->only(['user_id', 'account_type', 'type', 'direction', 'status']))
        ->toBe(['user_id' => $buyer->id, 'account_type' => 'user', 'type' => 'purchase', 'direction' => 'out', 'status' => 'completed'])
        ->and($purchase->amount)->toEqual(18)
        ->and($invoice->refresh()->status)->toBe('paid')
        ->and(OwnedCard::where('owner_id', $buyer->id)->count())->toBe(1)
        ->and($activity->refresh()->commission_amount)->toEqual(2.5)
        ->and($activity->is_active)->toBeTruthy();
});

/** An after-deal order that an admin priced at 40, with an open payment page for each invoice number. */
function dealOrder(string ...$invoiceNumbers): ServiceOrder
{
    $buyer = User::factory()->create();
    $page = servicePage();
    $priced = Invoice::forceCreate([
        'invoice_number' => 'priced', 'total_invoice' => 40, 'invoice_type' => 'deal_service', 'owner_id' => $buyer->id, 'owner_type' => 'user', 'status' => 'pending',
    ]);
    $order = ServiceOrder::forceCreate([
        'service_page_id' => $page->id, 'user_id' => $buyer->id, 'user_type' => 'user', 'invoice_id' => $priced->id,
        'status' => 'pending', 'payment_status' => 'pending', 'is_deal' => true, 'price_after_deal' => 40,
    ]);

    foreach ($invoiceNumbers as $number) {
        Invoice::forceCreate([
            'invoice_number' => $number, 'total_invoice' => 40, 'amount_minor' => 40000, 'currency' => 'OMR', 'invoice_type' => 'deal_service',
            'owner_id' => $buyer->id, 'owner_type' => 'user', 'status' => 'pending', 'payment_method' => 'stripe', 'gateway_session_id' => 'cs_'.$number,
        ]);
        ProvisionalData::forceCreate([
            'uniqueId' => 'provisional_'.$number, 'payment_id' => $number, 'expire_at' => now()->addHour(), 'service_order_id' => $order->id,
            'metadata' => json_encode(['items' => ['id' => $page->id]]),
        ]);
    }

    return $order;
}

/** Marks the payment of a deal invoice as referred by a promoter, who is paid once it is delivered. */
function referDeal(ServiceOrder $order, string $invoiceNumber): PromotionActivity
{
    $promoter = User::factory()->create();
    Promoter::forceCreate(['promoter_id' => $promoter->id, 'promoter_type' => 'user', 'referral_code' => 'DEAL', 'status' => 'active']);
    $activity = PromotionActivity::create([
        'promoter_id' => $promoter->id, 'promoter_type' => 'user', 'activity_type' => 'purchase',
        'ref_code' => 'DEAL', 'commission_amount' => 0, 'is_active' => false,
    ]);
    ProvisionalData::where('payment_id', $invoiceNumber)->update([
        'metadata' => json_encode(['activity_id' => $activity->id, 'items' => ['id' => $order->service_page_id]]),
    ]);

    return $activity;
}

function statusOf(string $invoiceNumber): string
{
    return Invoice::where('invoice_number', $invoiceNumber)->value('status');
}

it('delivers a deal paid from two payment pages once, and holds the second payment for a refund (BILL-101)', function () {
    $order = dealOrder('first', 'second');
    PromoterRatio::forceCreate(['id' => 1, 'purchase_ratio' => 2.5]);
    $activity = referDeal($order, 'second');

    foreach (['first', 'second', 'second'] as $delivery) {
        (new FulfillInvoiceJob($delivery, 40000, 'omr'))->handle();
    }

    expect([statusOf('first'), statusOf('second')])->toBe(['paid', Invoice::STATUS_REFUND_DUE])
        ->and($order->refresh()->invoice_id)->toBe(Invoice::firstWhere('invoice_number', 'first')->id)
        ->and($order->service->orders_count)->toBe(1)
        ->and(Transaction::count())->toBe(1)
        ->and((bool) $activity->refresh()->is_active)->toBeFalse();
});

it('cancels the invoice an admin priced the order with, but not one that has a payment page (SVC-201)', function (?string $session, string $status) {
    dealOrder('paid-one');
    Invoice::where('invoice_number', 'priced')->update(['gateway_session_id' => $session]);

    (new FulfillInvoiceJob('paid-one', 40000, 'omr'))->handle();

    expect(statusOf('priced'))->toBe($status)->and(statusOf('paid-one'))->toBe('paid');
})->with([
    'never had one' => [null, 'canceled'],
    'has one' => ['cs_open', 'pending'],
]);

it('delivers a paid order when the commission settings are missing (MKT-202)', function () {
    dealOrder('inv-ref');
    $activity = referDeal(ServiceOrder::sole(), 'inv-ref');

    (new FulfillInvoiceJob('inv-ref', 40000, 'omr'))->handle();

    expect(statusOf('inv-ref'))->toBe('paid')->and($activity->refresh()->commission_amount)->toEqual(0);
});

it('tells every admin about a paid order when the first account is not an admin (MSG-206)', function () {
    dealOrder('inv-note');
    $admins = User::factory()->count(2)->create(['role' => 'admin']);

    (new FulfillInvoiceJob('inv-note', 40000, 'omr'))->handle();

    expect(Notification::pluck('recipient_id')->all())->toBe($admins->pluck('id')->all())
        ->and(Notification::distinct()->pluck('sender_id')->all())->toBe([$admins[0]->id]);
});

it('shows admins the promoter\'s new totals right after a referred purchase is paid (MKT-203)', function () {
    PromoterRatio::forceCreate(['id' => 1, 'purchase_ratio' => 2.5]);
    referDeal(dealOrder('inv-total'), 'inv-total');

    (new FulfillInvoiceJob('inv-total', 40000, 'omr'))->handle();

    expect(Promoter::sole())->total_purchases->toBe(1)->total_earnings->toEqual(2.5);
});

it('delivers a paid order when the promoter\'s totals cannot be saved (MKT-203)', function () {
    PromoterRatio::forceCreate(['id' => 1, 'purchase_ratio' => 2.5]);
    $activity = referDeal(dealOrder('inv-total'), 'inv-total');
    Promoter::updating(fn () => throw new RuntimeException('totals not saved'));

    (new FulfillInvoiceJob('inv-total', 40000, 'omr'))->handle();

    expect(statusOf('inv-total'))->toBe('paid')->and((bool) $activity->refresh()->is_active)->toBeTrue();
});
