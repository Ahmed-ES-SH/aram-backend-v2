<?php

use App\Models\CardCategory;
use App\Models\User;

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

it('updates a card category and returns it', function () {
    $category = makeCardCategory();

    $this->actingAs(cardCategoriesAdmin(), 'sanctum')
        ->postJson("/api/update-card-category/{$category->id}", ['title_en' => 'Wellness'])
        ->assertOk()
        ->assertJsonPath('data.title_en', 'Wellness');

    expect($category->fresh()->title_en)->toBe('Wellness');
});
