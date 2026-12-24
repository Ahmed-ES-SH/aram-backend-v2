<?php

use App\Models\Category;
use App\Models\Keyword;
use App\Models\PrivacyPolicy;
use App\Models\SubCategory;
use App\Models\TermsCondition;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/*
 * Regression tests for the Content bugs fixed in Phase 10.
 */

function contentAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

it('answers 422 and 404 instead of 500 for bad Content requests', function (string $method, string $uri, int $status, bool $admin) {
    $client = $admin ? contentAdmin() : $this;

    $client->json($method, $uri)->assertStatus($status);
})->with([
    'variable data without an id' => ['GET', '/api/get-variable-data', 422, false],
    'video without an id' => ['GET', '/api/get-video', 422, false],
    'sub-categories without a parent' => ['GET', '/api/sub-categories-by-parent', 422, false],
    'missing home page section' => ['GET', '/api/get-section/999', 404, false],
    'missing category' => ['GET', '/api/category/999', 404, true],
    'missing FAQ' => ['GET', '/api/get-faq/999', 404, true],
]);

it('answers 422, not 500, for a keyword that already exists', function () {
    Keyword::create(['title' => 'design']);

    contentAdmin()->postJson('/api/add-keyword', ['title' => 'design'])->assertStatus(422);
});

it('keeps the other language when a privacy or terms point is updated', function (string $model, string $uri) {
    $point = $model::create(['content_en' => 'English', 'content_ar' => 'عربي']);

    contentAdmin()->postJson("/api/{$uri}/{$point->id}", ['content_en' => 'New English'])->assertOk();

    expect($point->fresh()->content_ar)->toBe('عربي')->and($point->fresh()->content_en)->toBe('New English');
})->with([
    'privacy point' => [PrivacyPolicy::class, 'update-user-point'],
    'terms point' => [TermsCondition::class, 'update-user-term'],
]);

it('searches sub-categories by title', function () {
    $parent = Category::forceCreate(['title_en' => 'Health', 'title_ar' => 'صحة', 'image' => 'x.png', 'bg_color' => '#fff', 'icon_name' => 'i']);
    SubCategory::forceCreate(['title_en' => 'Dentists', 'title_ar' => 'أطباء أسنان', 'image' => 'x.png', 'bg_color' => '#fff', 'icon_name' => 'i', 'parent_id' => $parent->id]);

    contentAdmin()->postJson('/api/sub-categories/search', ['query' => 'Dent'])->assertOk()->assertJsonCount(1, 'data');
});

it('filters a parent\'s sub-categories by a search term without answering 500', function () {
    $parent = Category::forceCreate(['title_en' => 'Health', 'title_ar' => 'صحة', 'image' => 'x.png', 'bg_color' => '#fff', 'icon_name' => 'i', 'is_active' => true]);
    foreach (['Dentists', 'Pharmacies'] as $title) {
        SubCategory::forceCreate(['title_en' => $title, 'title_ar' => $title, 'image' => 'x.png', 'bg_color' => '#fff', 'icon_name' => 'i', 'parent_id' => $parent->id, 'is_active' => true]);
    }

    $this->getJson("/api/sub-categories-by-parent?parent_id={$parent->id}&query=Dent")->assertOk()->assertJsonCount(1, 'data');
});

it('creates a slide with its uploaded image', function () {
    $slide = contentAdmin()->post('/api/dashboard/slides', [
        'image' => UploadedFile::fake()->image('slide.png'),
        'title' => json_encode(['en' => 'Cards', 'ar' => 'بطاقات']),
        'description' => ['en' => 'Save more', 'ar' => 'وفر'],
        'status' => 'active',
    ], ['Accept' => 'application/json'])->assertCreated()->json('data');

    File::delete(public_path(parse_url($slide['image'], PHP_URL_PATH)));
    expect($slide['image'])->toContain('/images/slides/slide_')
        ->and($this->getJson('/api/slides/active')->json('data.0.title.en'))->toBe('Cards');
});

it('refuses a slide image that is not an image', function () {
    contentAdmin()->post('/api/dashboard/slides', [
        'image' => UploadedFile::fake()->create('slide.svg', 1, 'image/svg+xml'),
        'title' => ['en' => 'a'], 'description' => ['en' => 'b'], 'status' => 'active',
    ], ['Accept' => 'application/json'])->assertJsonValidationErrorFor('image');
});
