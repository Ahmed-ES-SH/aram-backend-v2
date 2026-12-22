<?php

use App\Models\PendingServiceOrderFile;
use App\Models\ServiceCategory;
use App\Models\ServicePageContactMessage;
use App\Models\ServiceTracking;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/*
 * Regression tests for the Services bugs fixed in Phase 9.
 */

function servicesAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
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

    $url = app(App\Services\Billing\PendingOrderFileStore::class)->publish(PendingServiceOrderFile::sole());
    File::delete(public_path(parse_url($url, PHP_URL_PATH)));

    expect($url)->toStartWith('https://api.example.test/uploads/');
});
