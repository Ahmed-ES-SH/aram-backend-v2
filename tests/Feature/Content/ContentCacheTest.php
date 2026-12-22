<?php

use App\Models\Category;
use App\Models\Keyword;
use App\Models\User;

function cachedCategory(array $attributes = []): Category
{
    return Category::create($attributes + [
        'title_en' => 'Health', 'title_ar' => 'صحة', 'bg_color' => '#ffffff',
        'icon_name' => 'heart', 'image' => 'https://example.test/c.png', 'is_active' => true,
    ]);
}

it('answers a repeated guest request from the cache and shows an edit on the next one', function () {
    $category = cachedCategory();
    $this->getJson('/api/categories/all')->assertOk()->assertJsonPath('data.0.title_en', 'Health');

    expect(queriesFor(fn () => $this->getJson('/api/categories/all')->assertJsonPath('data.0.title_en', 'Health')))->toBe(0);

    $category->update(['title_en' => 'Wellness']);

    $this->getJson('/api/categories/all')->assertJsonPath('data.0.title_en', 'Wellness');
});

it('keeps one cache entry per language', function () {
    cachedCategory();

    $this->getJson('/api/categories/all', ['Accept-Language' => 'en'])->assertOk();

    expect(queriesFor(fn () => $this->getJson('/api/categories/all', ['Accept-Language' => 'ar'])->assertOk()))->toBeGreaterThan(0);
});

it('never serves a guest answer to an admin, who also sees inactive categories', function () {
    cachedCategory(['title_en' => 'Live']);
    cachedCategory(['title_en' => 'Hidden', 'is_active' => false]);
    $this->getJson('/api/categories/all')->assertJsonCount(1, 'data');

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->getJson('/api/categories/all')
        ->assertJsonCount(2, 'data');
});

it('does not cache free-text searches', function () {
    Keyword::create(['title' => 'dental']);
    $this->getJson('/api/keywords?query=dent')->assertOk();

    expect(queriesFor(fn () => $this->getJson('/api/keywords?query=dent')->assertOk()))->toBeGreaterThan(0);
});
