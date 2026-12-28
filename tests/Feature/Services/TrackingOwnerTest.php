<?php

use App\Events\Messaging\NotificationSent;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\PendingServiceOrderFile;
use App\Models\ServiceOrder;
use App\Models\ServicePage;
use App\Models\ServiceTracking;
use App\Models\ServiceTrackingFile;
use App\Models\User;
use App\Services\Billing\PendingOrderFileStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/*
 * Trackings an admin creates or edits: whose they are, whose order they carry, and what they hold.
 */

function trackingAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

function trackedOrder(User $owner, ServicePage $page): ServiceOrder
{
    return ServiceOrder::forceCreate(['service_page_id' => $page->id, 'user_id' => $owner->id, 'user_type' => 'user', 'status' => 'pending', 'payment_status' => 'pending']);
}

function trackingBody(ServiceOrder $order, array $changes = []): array
{
    return $changes + ['service_id' => $order->service_page_id, 'service_order_id' => $order->id, 'user_id' => $order->user_id, 'user_type' => 'user'];
}

function savedTracking(ServiceOrder $order, array $changes = []): ServiceTracking
{
    return ServiceTracking::forceCreate(trackingBody($order, $changes) + ['status' => 'pending', 'current_phase' => 'initiation']);
}

it('refuses a tracking for an account, order or service that does not fit', function (Closure $change, string $field) {
    $owner = User::factory()->create();
    $order = trackedOrder($owner, servicePage());
    $tracking = savedTracking($order);
    $changes = $change($order);

    trackingAdmin()->postJson('/api/dashboard/service-trackings', trackingBody($order, $changes))->assertJsonValidationErrorFor($field);
    trackingAdmin()->putJson("/api/dashboard/service-trackings/{$tracking->id}", $changes)->assertJsonValidationErrorFor($field);
})->with([
    'an account that does not exist' => [fn () => ['user_id' => 99999, 'service_order_id' => null], 'user_id'],
    'an organization that does not exist' => [fn () => ['user_type' => 'organization', 'user_id' => 99999, 'service_order_id' => null], 'user_id'],
    'an order of another user' => [fn () => ['user_id' => User::factory()->create()->id], 'service_order_id'],
    'an order of a user, for an organization with the same id' => [
        fn (ServiceOrder $order) => ['user_type' => 'organization', 'user_id' => Organization::factory()->create(['id' => $order->user_id])->id], 'service_order_id',
    ],
    'an order for another service' => [fn () => ['service_id' => ServicePage::forceCreate([
        'slug' => uniqid(), 'order' => 2, 'status' => 'active', 'type' => 'one_time', 'payment_type' => 'direct', 'price' => 1, 'price_before_discount' => 1,
    ])->id], 'service_order_id'],
]);

it('still edits a saved tracking that carries another account\'s order', function () {
    $tracking = savedTracking(trackedOrder(User::factory()->create(), servicePage()), ['user_id' => User::factory()->create()->id]);

    trackingAdmin()->putJson("/api/dashboard/service-trackings/{$tracking->id}", ['status' => 'completed', 'user_id' => (string) $tracking->user_id])->assertOk();

    expect($tracking->fresh()->status)->toBe('completed');
});

it('publishes the files of a new order once', function () {
    Storage::fake('local');
    $owner = User::factory()->create();
    $tracking = savedTracking(trackedOrder($owner, servicePage()), ['service_order_id' => null]);
    $order = trackedOrder($owner, $tracking->service);
    app(PendingOrderFileStore::class)->store([UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf')], $order->id);

    foreach (range(1, 2) as $save) {
        trackingAdmin()->putJson("/api/dashboard/service-trackings/{$tracking->id}", ['service_order_id' => $order->id])->assertOk();
    }

    $file = ServiceTrackingFile::sole();
    $path = public_path(parse_url($file->path, PHP_URL_PATH));
    expect($file->service_tracking_id)->toBe($tracking->id)
        ->and($path)->toBeFile()
        ->and(PendingServiceOrderFile::count())->toBe(0);
    File::delete($path);
});

it('keeps metadata sent as a JSON string as an object', function () {
    $order = trackedOrder(User::factory()->create(), servicePage());

    $id = trackingAdmin()->postJson('/api/dashboard/service-trackings', trackingBody($order, ['metadata' => '{"note":"ملاحظة"}']))
        ->assertCreated()->assertJsonPath('data.metadata.note', 'ملاحظة')->json('data.id');
    expect(ServiceTracking::find($id)->metadata)->toBe(['note' => 'ملاحظة']);

    trackingAdmin()->putJson("/api/dashboard/service-trackings/{$id}", ['metadata' => '{"note":"New"}'])->assertOk();
    expect(ServiceTracking::find($id)->metadata)->toBe(['note' => 'New']);

    trackingAdmin()->putJson("/api/dashboard/service-trackings/{$id}", ['metadata' => 'no JSON'])->assertJsonValidationErrorFor('metadata');
});

it('answers 422 for a new tracking with an empty status or phase, and has defaults without them', function () {
    $order = trackedOrder(User::factory()->create(), servicePage());

    foreach (['status', 'current_phase'] as $field) {
        trackingAdmin()->postJson('/api/dashboard/service-trackings', trackingBody($order, [$field => null]))->assertJsonValidationErrorFor($field);
    }
    trackingAdmin()->postJson('/api/dashboard/service-trackings', trackingBody($order))->assertCreated()
        ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.current_phase', 'initiation');
});

it('repairs metadata saved as JSON text', function () {
    $order = trackedOrder(User::factory()->create(), servicePage());
    $save = fn (mixed $metadata) => savedTracking($order, ['metadata' => $metadata]);
    [$text, $object, $plain] = [$save('{"note":"ملاحظة"}'), $save(['note' => 'Fine']), $save('Just words')];
    $stored = fn (ServiceTracking $tracking) => json_decode(DB::table('service_trackings')->where('id', $tracking->id)->value('metadata'), true);

    $this->artisan('trackings:decode-metadata', ['--dry-run' => true])->expectsOutputToContain("1 trackings would be repaired: {$text->id}")->assertSuccessful();
    expect($stored($text))->toBe('{"note":"ملاحظة"}');

    $this->artisan('trackings:decode-metadata')->assertSuccessful();
    expect($stored($text))->toBe(['note' => 'ملاحظة'])
        ->and($stored($object))->toBe(['note' => 'Fine'])
        ->and($stored($plain))->toBe('Just words');
});

it('says that an order already has an invoice in the caller\'s language', function (string $locale, string $message) {
    $order = trackedOrder(User::factory()->create(), servicePage());
    $body = ['order_id' => $order->id, 'invoice_type' => 'deal_service', 'total_invoice' => 40];
    trackingAdmin()->postJson('/api/dashboard/service-orders/invoices', $body)->assertCreated();

    trackingAdmin()->postJson('/api/dashboard/service-orders/invoices', $body, ['Accept-Language' => $locale])->assertConflict()->assertJsonPath('message', $message);
    expect(Invoice::count())->toBe(1);
})->with([
    'English' => ['en', 'This order already has an invoice.'],
    'Arabic' => ['ar', 'يوجد فاتورة لهذا الطلب بالفعل.'],
]);

it('names the sender\'s account type in the live event of a new tracking (MSG-207)', function () {
    Event::fake([NotificationSent::class]);
    $order = trackedOrder(User::factory()->create(), servicePage());

    trackingAdmin()->postJson('/api/dashboard/service-trackings', trackingBody($order))->assertCreated();

    Event::assertDispatched(NotificationSent::class, fn (NotificationSent $event) => $event->broadcastWith()['sender']['account_type'] === 'user');
});
