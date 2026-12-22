<?php

use App\Models\ServicePageContactMessage;
use App\Models\ServicePageGalleryImage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function queriesDuring(Closure $request): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $request();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

it('keeps visitor messages off the public service page and shows them to admins', function () {
    $page = servicePage();
    ServicePageContactMessage::forceCreate([
        'name' => 'Sara', 'email' => 'sara@example.com', 'phone' => '0100', 'message' => 'Hi', 'service_page_id' => $page->id,
    ]);

    $this->getJson("/api/service-pages/{$page->id}")->assertOk()->assertJsonMissingPath('data.messages');

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->getJson("/api/dashboard/service-pages/{$page->id}")
        ->assertOk()
        ->assertJsonPath('data.contact_messages.0.email', 'sara@example.com');
});

it('answers a repeated public page request from the cache with no queries', function (string $path) {
    $page = servicePage();
    $path = str_replace('{id}', (string) $page->id, $path);

    $first = $this->getJson($path)->assertOk()->json();

    expect(queriesDuring(fn () => expect($this->getJson($path)->assertOk()->json())->toBe($first)))->toBe(0);
})->with(['page' => '/api/service-pages/{id}', 'list' => '/api/service-pages']);

it('shows a section edit on the next request', function () {
    $page = servicePage();
    $this->getJson("/api/service-pages/{$page->id}")->assertJsonPath('data.gallery.images.0.alt', 'Logo');

    ServicePageGalleryImage::where('service_page_id', $page->id)->first()->update(['alt_en' => 'New logo']);

    $this->getJson("/api/service-pages/{$page->id}")->assertJsonPath('data.gallery.images.0.alt', 'New logo');
});

it('shows a new order count on the next request, though increment fires no saved event', function () {
    $page = servicePage();
    $this->getJson("/api/service-pages/{$page->id}")->assertJsonPath('data.orders_count', 0);

    $page->increment('orders_count');

    $this->getJson("/api/service-pages/{$page->id}")->assertJsonPath('data.orders_count', 1);
});
