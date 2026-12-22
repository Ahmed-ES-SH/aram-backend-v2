<?php

use App\Models\Category;
use App\Models\SubCategory;
use App\Models\User;

/*
 * Content access: the public sees active categories and sub-categories only, and newsletter
 * sign-ups are rate-limited.
 */

function categoryPair(): Category
{
    $active = null;
    foreach ([true, false] as $isActive) {
        $category = Category::forceCreate(['title_en' => 'C', 'title_ar' => 'ق', 'image' => 'x.png', 'bg_color' => '#fff', 'icon_name' => 'i', 'is_active' => $isActive]);
        SubCategory::forceCreate(['title_en' => 'S', 'title_ar' => 'ف', 'image' => 'x.png', 'bg_color' => '#fff', 'icon_name' => 'i', 'parent_id' => $category->id, 'is_active' => $isActive]);
        $active ??= $category;
    }

    return $active;
}

it('shows inactive categories and sub-categories to admins only', function (string $uri, int $publicCount) {
    categoryPair();

    $this->getJson($uri)->assertJsonCount($publicCount, 'data');
    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson($uri)->assertJsonCount(2, 'data');
})->with([
    'all categories' => ['/api/categories/all', 1],
    'categories page' => ['/api/categories', 1],
    'all sub-categories' => ['/api/sub-categories/all', 1],
]);

it('hides inactive categories from the public state filter', function () {
    categoryPair();

    $this->getJson('/api/categories/by-state?state=0')->assertNotFound();
});

it('lists only active sub-categories inside the public category list', function () {
    $active = categoryPair();
    SubCategory::forceCreate(['title_en' => 'Off', 'title_ar' => 'م', 'image' => 'x.png', 'bg_color' => '#fff', 'icon_name' => 'i', 'parent_id' => $active->id, 'is_active' => false]);

    $this->getJson('/api/categories/with-sub-categories')->assertJsonCount(1, 'data')->assertJsonCount(1, 'data.0.sub_categories');
});

it('limits newsletter sign-ups to five a minute from one address', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/members', ['email' => "user{$i}@example.com"])->assertAccepted();
    }

    $this->postJson('/api/members', ['email' => 'user6@example.com'])->assertStatus(429);
});
