<?php

use App\Models\Invoice;
use App\Models\ServiceOrder;
use App\Models\ServicePage;
use App\Models\ServicePageGalleryImage;
use App\Models\ServiceTracking;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Pusher\Pusher;

beforeEach(fn () => $this->mock(Pusher::class)->shouldReceive('trigger'));

function servicePage(): ServicePage
{
    $page = ServicePage::forceCreate([
        'slug' => 'logo-design', 'order' => 1, 'status' => 'active', 'type' => 'one_time',
        'payment_type' => 'after_deal', 'price' => 100, 'price_before_discount' => 100,
    ]);
    // The order resource shows the page's first gallery image.
    ServicePageGalleryImage::forceCreate([
        'service_page_id' => $page->id, 'path' => 'logo.png', 'alt_ar' => 'شعار', 'alt_en' => 'Logo',
    ]);

    return $page;
}

function orderWithTracking(User $owner): ServiceOrder
{
    $order = ServiceOrder::forceCreate([
        'service_page_id' => servicePage()->id, 'user_id' => $owner->id, 'user_type' => 'user',
        'status' => 'pending', 'payment_status' => 'pending',
    ]);
    $invoice = Invoice::forceCreate([
        'invoice_number' => fake()->uuid(), 'invoice_type' => 'service', 'total_invoice' => 100,
        'owner_id' => $owner->id, 'owner_type' => 'user',
    ]);
    ServiceTracking::forceCreate([
        'service_id' => $order->service_page_id, 'service_order_id' => $order->id, 'invoice_id' => $invoice->id,
        'user_id' => $owner->id, 'user_type' => 'user', 'status' => 'pending', 'current_phase' => 'initiation',
    ]);

    return $order;
}

it('records a new service order for the caller, whatever user the request names', function () {
    [$caller, $impersonated] = User::factory()->count(2)->create();

    actingAsAccount($caller)->postJson('/api/store-service-order', [
        'service_id' => servicePage()->id, 'files' => [], 'metadata' => json_encode(['slug' => 'logo-design', 'metadata' => ['note' => 'Blue']]),
        'user_id' => $impersonated->id, 'account_type' => 'user',
    ])->assertCreated();

    expect(ServiceOrder::sole()->user_id)->toBe($caller->id);
});

it('refuses another account\'s order and its tracking', function (string $uri) {
    [$owner, $other] = User::factory()->count(2)->create();
    $order = orderWithTracking($owner);
    $uri = strtr($uri, ['{order}' => $order->id, '{invoice}' => $order->tracking->first()->invoice_id]);

    actingAsAccount($other)->getJson($uri)->assertForbidden();
    actingAsAccount($owner)->getJson($uri)->assertOk();
})->with([
    'order' => '/api/user-service-orders/{order}',
    // Regression: until 2026-12-17 this route queried a missing order_id column and always failed.
    'tracking by order' => '/api/tracking-by-order/{order}',
    'tracking by invoice' => '/api/tracking-by-invoice/{invoice}',
]);

it('refuses to attach a file to another account\'s order', function () {
    [$owner, $other] = User::factory()->count(2)->create();
    $order = orderWithTracking($owner);

    actingAsAccount($other)->post('/api/uploads/temp', [
        'service_order_id' => $order->id, 'file' => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertForbidden();
});
