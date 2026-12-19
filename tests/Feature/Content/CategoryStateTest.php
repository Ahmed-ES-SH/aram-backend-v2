<?php

use App\Models\Category;
use App\Models\ServiceCategory;
use App\Models\SubCategory;
use App\Models\User;

/*
 * Turning a category on or off needs a true or false `is_active`.
 */

it('answers 422, not 500, when a category state change has no is_active', function (string $uri) {
    $category = Category::forceCreate(['title_en' => 'C', 'title_ar' => 'ق', 'image' => 'x.png', 'bg_color' => '#fff', 'icon_name' => 'i']);
    $ids = [
        'categories' => $category->id,
        'sub-categories' => SubCategory::forceCreate(['title_en' => 'S', 'title_ar' => 'ف', 'image' => 'x.png', 'bg_color' => '#fff', 'icon_name' => 'i', 'parent_id' => $category->id])->id,
        'service-categories' => ServiceCategory::forceCreate(['title_en' => 'D', 'title_ar' => 'ت', 'image' => 'x.png', 'bg_color' => '#fff', 'icon_name' => 'i'])->id,
    ];

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->putJson("/api/dashboard/{$uri}/{$ids[$uri]}/state", [])
        ->assertStatus(422);
})->with(['categories', 'sub-categories', 'service-categories']);
