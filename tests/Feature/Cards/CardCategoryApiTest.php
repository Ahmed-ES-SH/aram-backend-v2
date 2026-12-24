<?php

use App\Models\CardCategory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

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

    $this->actingAs(cardCategoriesAdmin(), 'sanctum')
        ->postJson("/api/update-card-category/{$category->id}", ['title_en' => 'Wellness'])
        ->assertOk()
        ->assertHeader('Deprecation', 'true')
        ->assertJsonPath('data.title_en', 'Wellness');
});

it('creates a category switched on only when asked', function (array $state, bool $isActive) {
    $category = $this->actingAs(cardCategoriesAdmin(), 'sanctum')->post('/api/dashboard/card-categories', [
        'title_en' => 'Health', 'title_ar' => 'صحة', 'bg_color' => '#fff', 'icon_name' => 'heart',
        'image' => UploadedFile::fake()->image('health.png'), ...$state,
    ], ['Accept' => 'application/json'])->assertCreated()->json('data');

    File::delete(public_path(parse_url($category['image'], PHP_URL_PATH)));
    expect((bool) $category['is_active'])->toBe($isActive);
})->with(['not sent' => [[], false], 'sent' => [['is_active' => 1], true]]);

it('refuses a colour that is not hex when a category is created', function () {
    $this->actingAs(cardCategoriesAdmin(), 'sanctum')->postJson('/api/dashboard/card-categories', ['bg_color' => 'red'])
        ->assertJsonPath('errors.bg_color', fn (string $error) => $error !== '');
});

it('deletes the images of a category and of its cards', function () {
    foreach ([$folder = 'images/cardcategories', $cards = 'images/cards'] as $path) {
        File::ensureDirectoryExists(public_path($path));
        File::put(public_path("{$path}/regression.png"), 'x');
    }
    $category = makeCardCategory(['image' => "http://localhost/{$folder}/regression.png"]);
    $category->cards()->create([
        'title' => 'Gold', 'description' => 'd', 'price' => 1, 'duration' => 1, 'image' => "http://localhost/{$cards}/regression.png", 'active' => true,
    ]);

    $this->actingAs(cardCategoriesAdmin(), 'sanctum')->deleteJson("/api/dashboard/card-categories/{$category->id}")->assertOk();

    expect(File::exists(public_path("{$folder}/regression.png")))->toBeFalse()
        ->and(File::exists(public_path("{$cards}/regression.png")))->toBeFalse();
});
