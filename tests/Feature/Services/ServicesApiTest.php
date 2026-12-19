<?php

use App\Models\ServiceCategory;
use App\Models\ServiceForm;
use App\Models\ServiceFormSubmission;
use App\Models\ServiceTracking;
use App\Models\User;

/*
 * The Services REST routes: service pages, categories, orders, trackings and form submissions.
 */

function serviceCategory(bool $active = true): ServiceCategory
{
    return ServiceCategory::forceCreate([
        'title_en' => 'Design', 'title_ar' => 'تصميم', 'bg_color' => '#fff', 'icon_name' => 'pen', 'image' => 'x.png', 'is_active' => $active,
    ]);
}

function submissionFor(User $owner): ServiceFormSubmission
{
    $form = ServiceForm::forceCreate(['service_page_id' => servicePage()->id, 'name_ar' => 'نموذج', 'name_en' => 'Brief']);

    return ServiceFormSubmission::forceCreate(['service_form_id' => $form->id, 'user_id' => $owner->id, 'user_type' => 'user']);
}

it('serves the public service page and category lists', function () {
    $page = servicePage();
    serviceCategory();

    $this->getJson("/api/service-pages/{$page->id}")->assertOk();
    $this->getJson('/api/service-categories/featured')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/service-categories/all')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/all-service-public-categories')->assertOk()->assertHeader('Deprecation', 'true');
});

it('lists the caller\'s service orders and shows one to its owner and to admins only', function () {
    $owner = User::factory()->create();
    $order = orderWithTracking($owner);

    actingAsAccount($owner)->getJson('/api/service-orders/mine')->assertOk()->assertJsonCount(1, 'data');
    actingAsAccount($owner)->getJson("/api/service-orders/{$order->id}")->assertOk();
    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson("/api/dashboard/service-orders/{$order->id}")->assertOk();
    actingAsAccount(User::factory()->create())->getJson("/api/service-orders/{$order->id}")->assertForbidden();
});

it('shows a tracking to its owner and lets the owner cancel it while pending', function () {
    $owner = User::factory()->create();
    $order = orderWithTracking($owner);
    $tracking = ServiceTracking::sole();

    actingAsAccount($owner)->getJson('/api/service-trackings/mine')->assertOk();
    actingAsAccount($owner)->getJson("/api/service-orders/{$order->id}/tracking")->assertOk();
    actingAsAccount(User::factory()->create())->getJson("/api/service-trackings/{$tracking->id}")->assertForbidden();
    actingAsAccount($owner)->getJson("/api/service-trackings/{$tracking->id}")->assertOk();
    actingAsAccount($owner)->postJson("/api/service-trackings/{$tracking->id}/cancel")->assertOk();

    expect($tracking->fresh()->status)->toBe(ServiceTracking::STATUS_CANCELLED);
});

it('shows a form submission to its owner and to admins only', function () {
    $owner = User::factory()->create();
    $submission = submissionFor($owner);

    actingAsAccount($owner)->getJson('/api/form-submissions/mine')->assertOk();
    actingAsAccount($owner)->getJson("/api/form-submissions/{$submission->id}")->assertOk();
    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson("/api/dashboard/form-submissions/{$submission->id}")->assertOk();
    actingAsAccount(User::factory()->create())->getJson("/api/form-submissions/{$submission->id}")->assertForbidden();
});

it('lets an admin manage service categories by REST paths', function () {
    $category = serviceCategory();
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $admin->getJson('/api/dashboard/service-categories/search?query=Des')->assertOk()->assertJsonCount(1, 'data');
    $admin->putJson("/api/dashboard/service-categories/{$category->id}/state", ['is_active' => false])->assertOk();
    $admin->deleteJson("/api/dashboard/service-categories/{$category->id}")->assertOk();

    expect(ServiceCategory::count())->toBe(0);
});

it('lets an admin change an order status and manage trackings by REST paths', function () {
    $order = orderWithTracking(User::factory()->create());
    $tracking = ServiceTracking::sole();
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $admin->putJson("/api/dashboard/service-orders/{$order->id}/status", ['status' => 'confirmed'])->assertOk();
    $admin->putJson("/api/dashboard/service-trackings/{$tracking->id}/status", ['status' => 'in_progress'])->assertOk();
    $admin->getJson('/api/dashboard/service-trackings/statistics')->assertOk()->assertJsonPath('data.total', 1);

    expect($order->fresh()->status)->toBe('confirmed')->and($tracking->fresh()->status)->toBe('in_progress');
});

it('no longer answers the admin order URLs that had no action behind them', function (string $method, string $uri) {
    actingAsAccount(User::factory()->create(['role' => 'admin']))->json($method, $uri)->assertNotFound();
})->with([
    ['POST', '/api/add-service-order'],
    ['GET', '/api/service-order/1'],
    ['POST', '/api/update-service-order/1'],
    ['DELETE', '/api/delete-service-order/1'],
]);
