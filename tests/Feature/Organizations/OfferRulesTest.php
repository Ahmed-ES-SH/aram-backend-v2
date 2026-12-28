<?php

use App\Models\Category;
use App\Models\Offer;
use App\Models\Organization;
use App\Models\User;

/*
 * Regression tests for the offer bugs in docs/INTEGRATION_BUGS_PLAN.md.
 */

function offerForm(Organization $organization, array $changes = []): array
{
    $categoryId = Category::create(['title_en' => 'Dental', 'title_ar' => 'أسنان', 'bg_color' => '#fff', 'icon_name' => 'tooth', 'image' => 'x.png'])->id;

    return [
        'title' => 'Ten off', 'discount_type' => 'percentage', 'discount_value' => 10, 'start_date' => now('Asia/Muscat')->toDateString(),
        'end_date' => now('Asia/Muscat')->addMonth()->toDateString(), 'organization_id' => $organization->id,
        'category_id' => $categoryId, 'categories' => [$categoryId], ...$changes,
    ];
}

it('takes the offer categories as a list or as a JSON string', function (bool $encoded) {
    $organization = Organization::factory()->create();
    $form = offerForm($organization);
    $categories = $form['categories'];

    actingAsAccount($organization)
        ->postJson('/api/offers', [...$form, 'categories' => $encoded ? json_encode($categories) : $categories])
        ->assertCreated();

    expect(Offer::sole()->categories->pluck('id')->all())->toBe($categories);
})->with(['list' => [false], 'JSON string' => [true]]);

it('keeps the categories of an offer when an update leaves them out', function () {
    $offer = offerFor(Organization::factory()->create());
    $offer->categories()->attach($offer->category_id);

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->putJson("/api/dashboard/offers/{$offer->id}", ['title' => 'New title'])->assertOk();

    expect($offer->categories()->count())->toBe(1);
});

it('answers 422, not 500, for an offer without an end date', function () {
    $organization = Organization::factory()->create();

    actingAsAccount($organization)->postJson('/api/offers', offerForm($organization, ['end_date' => null]))->assertUnprocessable();
});

it('checks a changed date against the date that stays', function (array $change, int $status) {
    $this->travelTo('2026-12-28 12:00:00');
    $offer = offerFor(Organization::factory()->create(), ['start_date' => '2026-12-20', 'end_date' => '2026-12-31']);

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->putJson("/api/dashboard/offers/{$offer->id}", $change)->assertStatus($status);
})->with([
    'end on the saved start' => [['end_date' => '2026-12-20'], 200],
    'end before the saved start' => [['end_date' => '2026-12-19'], 422],
    'start on the saved end' => [['start_date' => '2026-12-31'], 200],
    'start after the saved end' => [['start_date' => '2027-01-01'], 422],
    'the saved start of a running offer sent back' => [['start_date' => '2026-12-20'], 200],
    'a new start in the past' => [['start_date' => '2026-12-19'], 422],
]);

it('lists only current offers of published organizations', function (array $offer, string $organizationStatus, int $listed) {
    offerFor(Organization::factory()->create(['status' => $organizationStatus]), $offer);

    $this->getJson('/api/offers')->assertOk()->assertJsonCount($listed, 'data');
})->with([
    'ends today' => [fn () => ['end_date' => now('Asia/Muscat')->toDateString()], 'published', 1],
    'ended yesterday' => [fn () => ['end_date' => now('Asia/Muscat')->subDay()->toDateString()], 'published', 0],
    'waiting' => [['status' => 'waiting'], 'published', 0],
    'unpublished organization' => [[], 'not_published', 0],
]);

it('shows offers that are not public only to their organization and admins', function () {
    $organization = Organization::factory()->create(['status' => 'published']);
    $offer = offerFor($organization, ['status' => 'waiting']);

    foreach ([User::factory()->create(), Organization::factory()->create()] as $other) {
        actingAsAccount($other)->getJson("/api/offers/{$offer->id}")->assertNotFound();
        actingAsAccount($other)->getJson("/api/organizations/{$organization->id}/offers/all")->assertForbidden();
        actingAsAccount($other)->getJson("/api/account-offers?id={$organization->id}")->assertForbidden();
    }
    foreach ([$organization, User::factory()->create(['role' => 'admin'])] as $manager) {
        actingAsAccount($manager)->getJson("/api/offers/{$offer->id}")->assertOk();
        actingAsAccount($manager)->getJson("/api/organizations/{$organization->id}/offers/all")->assertOk();
    }
});
