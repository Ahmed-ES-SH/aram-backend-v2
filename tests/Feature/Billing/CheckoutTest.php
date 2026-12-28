<?php

use App\Models\Card;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Promoter;
use App\Models\ServiceOrder;
use App\Models\ServicePage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Stripe\ApiRequestor;
use Tests\Support\FakeStripeHttpClient;

beforeEach(function () {
    config(['services.stripe.secret' => 'sk_test_fake', 'services.stripe.currency' => 'omr']);
    // Stripe's API is the system boundary; the fake records what we send it.
    $this->stripe = new FakeStripeHttpClient;
    ApiRequestor::setHttpClient($this->stripe);
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

function checkoutCard(string $price, bool $active = true): Card
{
    $categoryId = DB::table('card_categories')->insertGetId([
        'title_en' => 'Gold', 'title_ar' => 'ذهبي', 'bg_color' => '#000', 'icon_name' => 'star', 'image' => 'x.png', 'is_active' => true,
    ]);

    return Card::forceCreate([
        'title' => 'Gold card', 'description' => 'd', 'price_before_discount' => $price, 'price' => $price,
        'duration' => '12 months', 'image' => 'x.png', 'active' => $active, 'category_id' => $categoryId,
    ]);
}

function checkoutService(string $paymentType = 'direct'): ServicePage
{
    return ServicePage::forceCreate([
        'slug' => 'logo-design-'.uniqid(), 'price' => '25.00', 'price_before_discount' => '30.00',
        'type' => 'one_time', 'payment_type' => $paymentType, 'status' => 'active', 'order' => 1,
    ]);
}

it('prices cards from the database and ignores a price sent by the client', function () {
    $card = checkoutCard('12.50');
    actingAsAccount($buyer = User::factory()->create());

    $response = $this->postJson('/api/payment/create-session', [
        'data_type' => 'cards',
        'items' => [['id' => $card->id, 'quantity' => 2, 'price' => '0.01']],
        'total_invoice' => '0.01',
    ])->assertCreated();

    $line = $this->stripe->lastParams()['line_items'][0];
    expect($line['price_data']['unit_amount'])->toBe(12500)
        ->and($line['quantity'])->toBe(2)
        ->and($line['price_data']['currency'])->toBe('omr');

    $invoice = Invoice::sole();
    expect($invoice->amount_minor)->toBe(25000)
        ->and($invoice->owner_id)->toBe($buyer->id)
        ->and($invoice->status)->toBe('pending')
        ->and($invoice->gateway_session_id)->toBe('cs_test_123')
        ->and($response->json('data.url'))->toBe('https://checkout.stripe.com/c/pay/cs_test_123');
});

it('refuses a card that is no longer on sale', function () {
    $card = checkoutCard('12.50', active: false);
    actingAsAccount(User::factory()->create());

    $this->postJson('/api/payment/create-session', [
        'data_type' => 'cards', 'items' => [['id' => $card->id, 'quantity' => 1]],
    ])->assertUnprocessable();

    expect($this->stripe->requests)->toBeEmpty()->and(Invoice::count())->toBe(0);
});

it('refuses a card whose category is switched off (CARD-201)', function () {
    $card = checkoutCard('12.50');
    $card->category->update(['is_active' => false]);
    actingAsAccount(User::factory()->create());

    $this->postJson('/api/payment/create-session', [
        'data_type' => 'cards', 'items' => [['id' => $card->id, 'quantity' => 1]],
    ])->assertUnprocessable();

    expect(Invoice::count())->toBe(0);
});

it('answers 422 for answers that are not valid JSON, and keeps valid ones (BILL-108)', function (string $answers, int $status, ?array $saved) {
    actingAsAccount(User::factory()->create())->postJson('/api/payment/create-session', [
        'data_type' => 'service', 'service_id' => checkoutService()->id, 'service_metadata' => $answers,
    ])->assertStatus($status);

    expect(ServiceOrder::first()?->metadata)->toBe($saved);
})->with([
    'valid JSON' => ['{"size":"A4"}', 201, ['size' => 'A4']],
    'cut off' => ['{"size":"A4"', 422, null],
]);

it('answers a refused booking in English when the app language has no text for it (BILL-202)', function () {
    $organization = Organization::factory()->create();
    $organization->forceFill(['booking_status' => true, 'confirmation_price' => '7.00'])->save();
    config(['app.locale' => 'fr']);

    actingAsAccount(User::factory()->create())->postJson('/api/payment/create-session', [
        'data_type' => 'book', 'organization_id' => $organization->id, 'start_time' => now()->subDay()->toDateTimeString(),
    ])->assertJsonValidationErrorFor('start_time');
});

it('charges a booking at the organization\'s confirmation price', function () {
    $organization = Organization::factory()->create();
    $organization->forceFill(['booking_status' => true, 'confirmation_price' => '7.00'])->save();
    actingAsAccount(User::factory()->create());

    $this->postJson('/api/payment/create-session', [
        'data_type' => 'book', 'organization_id' => $organization->id, 'start_time' => now()->addDay()->setTime(10, 0)->toDateTimeString(),
    ])->assertCreated();

    expect($this->stripe->lastParams()['line_items'][0]['price_data']['unit_amount'])->toBe(7000);
});

it('does not let an organization account pay for a booking', function () {
    $organization = Organization::factory()->create();
    $organization->forceFill(['booking_status' => true, 'confirmation_price' => '7.00'])->save();
    actingAsAccount(Organization::factory()->create());

    $this->postJson('/api/payment/create-session', [
        'data_type' => 'book', 'organization_id' => $organization->id, 'start_time' => now()->addDay()->setTime(10, 0)->toDateTimeString(),
    ])->assertForbidden();
});

it('refuses to sell an after-deal service directly', function () {
    $service = checkoutService('after_deal');
    actingAsAccount(User::factory()->create());

    $this->postJson('/api/payment/create-session', ['data_type' => 'service', 'service_id' => $service->id])
        ->assertUnprocessable();
});

it('lets only the order\'s owner pay its deal, at the agreed price', function (bool $isOwner, int $status) {
    $owner = User::factory()->create();
    $order = ServiceOrder::forceCreate([
        'service_page_id' => checkoutService('after_deal')->id, 'user_id' => $owner->id, 'user_type' => 'user',
        'status' => 'pending', 'payment_status' => 'pending', 'is_deal' => true, 'price_after_deal' => '40.00',
    ]);
    actingAsAccount($isOwner ? $owner : User::factory()->create());

    $this->postJson('/api/payment/create-session', ['data_type' => 'deal_service', 'order_id' => $order->id])
        ->assertStatus($status);

    $sent = $this->stripe->requests ? $this->stripe->lastParams()['line_items'][0]['price_data']['unit_amount'] : null;
    expect($sent)->toBe($isOwner ? 40000 : null);
})->with([
    'owner' => [true, 201],
    'another account' => [false, 403],
]);

it('takes the referral discount off the whole order in one line', function () {
    $card = checkoutCard('20.00');
    Promoter::forceCreate([
        'promoter_id' => User::factory()->create()->id, 'promoter_type' => 'user',
        'discount_percentage' => '10.00', 'referral_code' => 'SAVE10', 'status' => 'active',
    ]);
    actingAsAccount(User::factory()->create());

    $this->postJson('/api/payment/create-session', [
        'data_type' => 'cards', 'items' => [['id' => $card->id, 'quantity' => 1]], 'ref_code' => 'SAVE10',
    ])->assertCreated();

    $lines = $this->stripe->lastParams()['line_items'];
    expect($lines)->toHaveCount(1)
        ->and($lines[0]['price_data']['unit_amount'])->toBe(18000)
        ->and(Invoice::sole()->only(['amount_minor', 'discount']))->toBe(['amount_minor' => 18000, 'discount' => '2.00']);
});

it('gives a promoter no discount and no commission for their own code', function () {
    $card = checkoutCard('20.00');
    $promoter = User::factory()->create();
    Promoter::forceCreate([
        'promoter_id' => $promoter->id, 'promoter_type' => 'user',
        'discount_percentage' => '10.00', 'referral_code' => 'MINE10', 'status' => 'active',
    ]);
    actingAsAccount($promoter);

    $this->postJson('/api/payment/create-session', [
        'data_type' => 'cards', 'items' => [['id' => $card->id, 'quantity' => 1]], 'ref_code' => 'MINE10',
    ])->assertCreated();

    expect($this->stripe->lastParams()['line_items'][0]['price_data']['unit_amount'])->toBe(20000)
        ->and(Invoice::sole()->discount)->toEqual(0)
        ->and(App\Models\PromotionActivity::count())->toBe(0);
});

it('cancels the invoice and answers 502 when Stripe refuses the session', function () {
    ApiRequestor::setHttpClient(new FakeStripeHttpClient(400, ['error' => ['type' => 'invalid_request_error', 'message' => 'bad']]));
    $card = checkoutCard('12.50');
    actingAsAccount(User::factory()->create());

    $this->postJson('/api/payment/create-session', [
        'data_type' => 'cards', 'items' => [['id' => $card->id, 'quantity' => 1]],
    ])->assertStatus(502);

    expect(Invoice::sole()->status)->toBe('canceled');
});

it('shows an invoice\'s status only to the account that owns it', function (bool $isOwner, int $status) {
    $owner = User::factory()->create();
    $invoice = Invoice::forceCreate([
        'invoice_number' => 'inv-1', 'total_invoice' => '5.00', 'invoice_type' => 'cards',
        'owner_id' => $owner->id, 'owner_type' => 'user', 'status' => 'paid',
    ]);
    actingAsAccount($isOwner ? $owner : User::factory()->create());

    $this->getJson("/api/payment/invoices/{$invoice->invoice_number}/status")->assertStatus($status);
})->with([
    'owner' => [true, 200],
    'another account' => [false, 403],
]);

// Before Stripe, POST /payment/callback fulfilled an invoice without checking that it was paid.
it('no longer fulfills an invoice from a client callback', function () {
    actingAsAccount(User::factory()->create());

    $this->postJson('/api/payment/callback', ['invoice_number' => 'inv-1'])->assertNotFound();
});

it('refuses a paid booking for a time that cannot be booked (BILL-1)', function (string $time, bool $blocked) {
    $organization = Organization::factory()->create();
    $organization->forceFill(['booking_status' => true, 'confirmation_price' => '7.00'])->save();
    $start = now()->addDay()->setTimeFromTimeString($time);
    if ($blocked) {
        App\Models\Appointment::factory()->create([
            'organization_id' => $organization->id, 'user_id' => null, 'status' => 'cancelled_by_org',
            'start_time' => $start, 'end_time' => $start->copy()->addHour(),
        ]);
    }
    actingAsAccount(User::factory()->create());

    $this->postJson('/api/payment/create-session', [
        'data_type' => 'book', 'organization_id' => $organization->id, 'start_time' => $start->toDateTimeString(),
    ])->assertUnprocessable()->assertJsonValidationErrorFor('start_time');

    expect($this->stripe->requests)->toBeEmpty()->and(Invoice::count())->toBe(0);
})->with([
    'outside working hours' => ['20:00', false],
    'blocked by the organization' => ['11:00', true],
]);
