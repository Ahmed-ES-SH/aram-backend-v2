<?php

use App\Models\ServiceCategory;
use App\Models\ServicePageContactMessage;
use App\Models\ServiceTracking;
use App\Models\User;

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
