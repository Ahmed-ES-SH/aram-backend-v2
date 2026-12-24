<?php

use App\Models\Invoice;
use App\Models\PendingServiceOrderFile;
use App\Models\ServiceCategory;
use App\Models\ServiceForm;
use App\Models\ServiceFormSubmission;
use App\Models\ServiceOrder;
use App\Models\ServicePage;
use App\Models\ServicePageContactMessage;
use App\Models\ServiceTracking;
use App\Models\ServiceTrackingFile;
use App\Models\User;
use App\Services\Billing\PendingOrderFileStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/*
 * Regression tests for the Services bugs fixed in Phase 9.
 */

function servicesAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

function serviceFormOn(ServicePage $page): ServiceForm
{
    return ServiceForm::create(['service_page_id' => $page->id, 'name_ar' => 'نموذج', 'name_en' => 'Form', 'is_active' => true]);
}

it('lists active service pages instead of answering 500', function () {
    servicePage();

    $this->getJson('/api/service-pages')->assertOk()->assertJsonCount(1, 'data');
});

it('updates and deletes the service contact message in the URL', function () {
    $message = ServicePageContactMessage::forceCreate([
        'name' => 'Sara', 'email' => 'sara@example.com', 'phone' => '1', 'message' => 'Hi', 'service_page_id' => servicePage()->id,
    ]);

    servicesAdmin()->postJson("/api/update-service-message/{$message->id}", ['status' => 'completed'])->assertOk();
    expect($message->fresh()->status)->toBe('completed');

    servicesAdmin()->deleteJson("/api/delete-service-message/{$message->id}")->assertOk();
    expect(ServicePageContactMessage::count())->toBe(0);
});

it('changes a service category\'s state without answering 500', function () {
    $category = ServiceCategory::forceCreate(['title_en' => 'Design', 'title_ar' => 'تصميم', 'bg_color' => '#fff', 'icon_name' => 'pen', 'image' => 'x.png', 'is_active' => true]);

    servicesAdmin()->postJson("/api/update-service-category-state/{$category->id}", ['is_active' => false])->assertOk();

    expect($category->fresh()->is_active)->toBeFalsy();
});

it('answers 404, not 500, for a service category that does not exist', function () {
    servicesAdmin()->getJson('/api/service-category/999')->assertNotFound();
});

it('ignores an unknown sort column on the admin tracking list instead of answering 500', function () {
    orderWithTracking(User::factory()->create());

    servicesAdmin()->getJson('/api/service-trackings?sort_by=password')->assertOk();
});

it('answers 422, not 500, for bad input on the admin routes', function (string $uri) {
    $page = servicePage();
    $form = serviceFormOn($page);
    $ids = [
        '{order}' => ServiceOrder::forceCreate(['service_page_id' => $page->id, 'user_id' => 1, 'user_type' => 'user', 'status' => 'pending', 'payment_status' => 'pending'])->id,
        '{message}' => ServicePageContactMessage::forceCreate(['name' => 'Sara', 'email' => 'sara@example.com', 'phone' => '1', 'message' => 'Hi', 'service_page_id' => $page->id])->id,
        '{submission}' => ServiceFormSubmission::forceCreate(['service_form_id' => $form->id, 'user_id' => 1, 'user_type' => 'user', 'status' => 'pending'])->id,
        '{form}' => $form->id,
    ];

    servicesAdmin()->putJson('/api/dashboard/'.strtr($uri, $ids), ['status' => 'unknown'])->assertUnprocessable();
})->with([
    'order status' => 'service-orders/{order}/status',
    'contact message status' => 'service-messages/{message}',
    'submission status' => 'form-submissions/{submission}/status',
    'field order' => 'service-forms/{form}/fields/order',
]);

it('links an admin-created tracking to its order', function () {
    $owner = User::factory()->create();
    $order = orderWithTracking($owner);
    ServiceTracking::query()->delete();

    servicesAdmin()->postJson('/api/dashboard/service-trackings', [
        'service_id' => $order->service_page_id, 'service_order_id' => $order->id, 'user_id' => $owner->id, 'user_type' => 'user',
    ])->assertCreated();

    expect(ServiceTracking::sole()->service_order_id)->toBe($order->id);
});

it('creates the invoice on the order the admin chose, with its tax, for the account that placed it', function () {
    $owner = User::factory()->create();
    $page = servicePage();
    [$older, $chosen] = collect([1, 2])->map(fn () => ServiceOrder::forceCreate([
        'service_page_id' => $page->id, 'user_id' => $owner->id, 'user_type' => 'user', 'status' => 'pending', 'payment_status' => 'pending',
    ]))->all();
    $body = ['order_id' => $chosen->id, 'invoice_type' => 'deal_service', 'total_invoice' => 40, 'tax_amount' => 2];

    $invoice = servicesAdmin()->postJson('/api/dashboard/service-orders/invoices', $body)->assertCreated()->json('data');

    expect($chosen->fresh()->invoice_id)->toBe($invoice['id'])
        ->and($older->fresh()->invoice_id)->toBeNull()
        ->and(Invoice::sole())->tax_amount->toEqual(2)->owner_id->toBe($owner->id);
    servicesAdmin()->postJson('/api/dashboard/service-orders/invoices', $body)->assertConflict();
});

it('applies the date filter to the per-service tracking counts', function () {
    orderWithTracking(User::factory()->create());
    ServiceTracking::query()->update(['created_at' => now()->subYear()]);

    servicesAdmin()->getJson('/api/service-tracking-statistics?from_date='.now()->toDateString())
        ->assertOk()
        ->assertJsonPath('data.total', 0)
        ->assertJsonCount(0, 'data.by_service');
});

it('removes the file from disk when a pending upload is deleted', function () {
    $user = User::factory()->create();
    $order = orderWithTracking($user);
    File::ensureDirectoryExists(public_path('uploads/temp-files'));
    File::put(public_path('uploads/temp-files/regression_test.pdf'), 'x');
    $pending = PendingServiceOrderFile::forceCreate([
        'uuid' => 'regression-uuid', 'disk' => 'public_path', 'service_order_id' => $order->id,
        'file_path' => 'http://localhost/uploads/temp-files/regression_test.pdf', 'original_name' => 'a.pdf',
        'mime_type' => 'application/pdf', 'size' => 1, 'expires_at' => now()->addHour(),
    ]);

    actingAsAccount($user)->deleteJson("/api/uploads/temp/{$pending->uuid}")->assertOk();

    expect(File::exists(public_path('uploads/temp-files/regression_test.pdf')))->toBeFalse();
});

// Regression: the URL came from env('BACK_END_URL'), which is null once the config is cached.
it('builds the URL of a published upload from the configured backend URL', function () {
    config(['app.backend_url' => 'https://api.example.test']);
    $user = User::factory()->create();
    $order = orderWithTracking($user);

    actingAsAccount($user)->post('/api/uploads/temp', [
        'service_order_id' => $order->id, 'file' => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertSuccessful();

    app(PendingOrderFileStore::class)->attachTo($order->tracking()->sole());
    $url = ServiceTrackingFile::sole()->path;
    File::delete(public_path(parse_url($url, PHP_URL_PATH)));

    expect($url)->toStartWith('https://api.example.test/uploads/');
});
