<?php

use App\Models\CardCategory;
use App\Models\User;

/*
 * The card category endpoints, plus the old URLs that stay as deprecated aliases
 * until the final cleanup phase.
 */

function cardCategoriesAdmin(): User
{
    return User::factory()->create(['role' => 'admin']);
}

function makeCardCategory(array $attributes = []): CardCategory
{
    return CardCategory::create($attributes + [
        'title_en' => 'Health',
        'title_ar' => 'صحة',
        'bg_color' => '#ffffff',
        'icon_name' => 'heart',
        'image' => 'https://example.test/images/cardcategories/health.png',
        'is_active' => true,
    ]);
}

it('lists categories and filters them by active state', function () {
    makeCardCategory(['title_en' => 'On']);
    makeCardCategory(['title_en' => 'Off', 'is_active' => false]);

    $this->getJson('/api/card-categories')->assertOk()->assertJsonCount(2, 'data');

    $this->getJson('/api/card-categories?is_active=0')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title_en', 'Off');
});

it('answers 404 with no body when there are no categories', function () {
    $this->getJson('/api/card-categories/all')->assertNotFound();
});

it('lists only active categories on the public list', function () {
    makeCardCategory(['title_en' => 'On']);
    makeCardCategory(['title_en' => 'Off', 'is_active' => false]);

    $this->getJson('/api/card-categories/public')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title_en', 'On');
});

it('searches categories by English title', function () {
    makeCardCategory(['title_en' => 'Health']);
    makeCardCategory(['title_en' => 'Travel']);

    $this->actingAs(cardCategoriesAdmin(), 'sanctum')
        ->getJson('/api/dashboard/card-categories/search?query=Trav')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title_en', 'Travel');
});

it('requires a search term', function () {
    $this->actingAs(cardCategoriesAdmin(), 'sanctum')
        ->getJson('/api/dashboard/card-categories/search')
        ->assertUnprocessable();
});

it('updates a card category and returns it', function () {
    $category = makeCardCategory();

    $this->actingAs(cardCategoriesAdmin(), 'sanctum')
        ->putJson("/api/dashboard/card-categories/{$category->id}", ['title_en' => 'Wellness'])
        ->assertOk()
        ->assertJsonPath('data.title_en', 'Wellness');

    expect($category->fresh()->title_en)->toBe('Wellness');
});

it('turns a category off', function () {
    $category = makeCardCategory();

    $this->actingAs(cardCategoriesAdmin(), 'sanctum')
        ->patchJson("/api/dashboard/card-categories/{$category->id}/state", ['is_active' => false])
        ->assertOk();

    expect($category->fresh()->is_active)->toBeFalsy();
});

it('refuses a state change without is_active', function () {
    $category = makeCardCategory();

    $this->actingAs(cardCategoriesAdmin(), 'sanctum')
        ->patchJson("/api/dashboard/card-categories/{$category->id}/state", [])
        ->assertUnprocessable();
});

it('answers 404 for a category that does not exist', function () {
    $this->actingAs(cardCategoriesAdmin(), 'sanctum')
        ->getJson('/api/dashboard/card-categories/999999')
        ->assertNotFound();
});

it('keeps the old category URLs working as deprecated aliases', function () {
    $category = makeCardCategory(['is_active' => false]);

    $this->getJson('/api/card-categories-by-state?state=0')
        ->assertOk()
        ->assertHeader('Deprecation', 'true')
        ->assertJsonPath('data.0.id', $category->id);

    $this->getJson('/api/all-card-public-categories')
        ->assertOk()
        ->assertHeader('Link', '</api/card-categories/all>; rel="successor-version"');

    $this->actingAs(cardCategoriesAdmin(), 'sanctum')
        ->postJson("/api/update-card-category/{$category->id}", ['title_en' => 'Wellness'])
        ->assertOk()
        ->assertHeader('Deprecation', 'true')
        ->assertJsonPath('data.title_en', 'Wellness');
});
