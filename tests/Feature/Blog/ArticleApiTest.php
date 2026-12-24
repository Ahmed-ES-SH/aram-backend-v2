<?php

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Tag;
use App\Models\User;
use App\Services\Media\ImageService;
use Illuminate\Http\UploadedFile;

/*
 * The article and article category endpoints, plus the old URLs that stay as
 * deprecated aliases until the final cleanup phase. ImageService is mocked where an
 * image is written or deleted, so no file lands under public/.
 */

function blogAdmin(): User
{
    return User::factory()->create(['role' => 'admin']);
}

function makeArticleCategory(array $attributes = []): ArticleCategory
{
    return ArticleCategory::forceCreate($attributes + [
        'title_ar' => 'أخبار', 'title_en' => 'News', 'bg_color' => '#ffffff', 'icon_name' => 'news',
        'image' => 'https://example.test/images/articleCategories/news.png',
    ]);
}

function makeArticle(array $attributes = []): Article
{
    return Article::forceCreate($attributes + [
        'title_ar' => 'مقال', 'title_en' => 'Article', 'content_ar' => 'نص', 'content_en' => 'Text',
        'status' => 'published',
        'category_id' => $attributes['category_id'] ?? makeArticleCategory()->id,
        'author_id' => User::factory()->create()->id,
    ]);
}

function fakeArticleImageUploads(): void
{
    test()->mock(ImageService::class, function ($mock) {
        $mock->shouldReceive('ImageUploaderwithvariable')->andReturnUsing(function ($request, $model) {
            $model->image = 'https://example.test/uploaded.png';
            $model->save();
        });
        $mock->shouldReceive('deleteOldImage');
    });
}

it('lists only published articles on the public lists', function () {
    makeArticle(['title_en' => 'Live', 'views' => 5]);
    makeArticle(['title_en' => 'Hidden', 'status' => 'draft', 'views' => 50]);

    $this->getJson('/api/articles/top')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title_en', 'Live');
    $this->getJson('/api/articles/latest')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/articles/random')->assertOk()->assertJsonCount(1, 'data');
});

it('answers 404 with no body when there are no published articles', function () {
    makeArticle(['status' => 'draft']);

    $this->getJson('/api/articles/top')->assertNotFound();
});

it('searches published articles ignoring Arabic letter variants', function () {
    makeArticle(['title_ar' => 'مقالة جديدة']);
    makeArticle(['title_ar' => 'مقالة مسودة', 'status' => 'draft']);

    // "ه" matches the stored "ة".
    $this->getJson('/api/articles/search?search_content=مقاله')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/articles/search')->assertUnprocessable();
});

it('lists articles by status, filtered by text and category', function () {
    $category = makeArticleCategory();
    makeArticle(['title_en' => 'Laravel tips', 'category_id' => $category->id]);
    makeArticle(['title_en' => 'Next.js tips']);

    $this->getJson('/api/articles/status/published?query=laravel')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/articles/status/published?category={$category->id}")->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/articles/status/unknown')->assertNotFound();
});

it('lists published articles with a tag and counts only those', function () {
    $tag = Tag::create(['tag' => 'php']);
    $category = makeArticleCategory();
    makeArticle(['category_id' => $category->id])->tags()->attach($tag);
    makeArticle()->tags()->attach($tag);
    makeArticle(['status' => 'draft'])->tags()->attach($tag);

    $this->getJson("/api/articles/by-tag?tag_id={$tag->id}&category={$category->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data.articles')
        ->assertJsonPath('data.pagination.total', 1);
});

it('shows one article and answers 404 for a missing one', function () {
    $article = makeArticle();

    $this->getJson("/api/articles/{$article->id}")->assertOk()->assertJsonPath('data.id', $article->id);
    $this->getJson('/api/articles/999999')->assertNotFound();
});

it('lets an admin create, update, search and delete an article', function () {
    fakeArticleImageUploads();
    $admin = blogAdmin();
    $category = makeArticleCategory();

    $id = $this->actingAs($admin, 'sanctum')->postJson('/api/dashboard/articles', [
        'title_en' => 'Draft post', 'title_ar' => 'مسودة', 'content_en' => 'Body', 'content_ar' => 'نص',
        'status' => 'draft', 'category_id' => $category->id, 'author_id' => $admin->id,
        'image' => UploadedFile::fake()->create('post.png', 10, 'image/png'),
    ])->assertCreated()->assertJsonPath('data.image', 'https://example.test/uploaded.png')->json('data.id');

    $this->putJson("/api/dashboard/articles/{$id}", ['title_en' => 'Renamed'])->assertOk()->assertJsonPath('data.title_en', 'Renamed');
    $this->getJson('/api/dashboard/articles?status=draft')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/dashboard/articles/search?search_content=Renamed')->assertOk()->assertJsonCount(1, 'data');
    $this->deleteJson("/api/dashboard/articles/{$id}")->assertOk();

    expect(Article::count())->toBe(0);
});

it('keeps the admin article screens for admins only', function () {
    $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/dashboard/articles')->assertForbidden();
});

it('lists article categories and lets an admin manage them', function () {
    fakeArticleImageUploads();
    makeArticleCategory(['title_en' => 'Health']);

    $this->getJson('/api/article-categories')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/article-categories/public')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/article-categories/all')->assertOk()->assertJsonCount(1, 'data');

    $id = $this->actingAs(blogAdmin(), 'sanctum')->postJson('/api/dashboard/article-categories', [
        'title_en' => 'Travel', 'title_ar' => 'سفر', 'bg_color' => '#000000', 'icon_name' => 'plane',
        'image' => UploadedFile::fake()->create('travel.png', 10, 'image/png'),
    ])->assertCreated()->json('data.id');

    $this->getJson('/api/dashboard/article-categories/search?query=Trav')->assertOk()->assertJsonCount(1, 'data');
    $this->putJson("/api/dashboard/article-categories/{$id}", ['title_en' => 'Trips'])->assertOk()->assertJsonPath('data.title_en', 'Trips');
    $this->getJson("/api/dashboard/article-categories/{$id}")->assertOk();
    $this->deleteJson("/api/dashboard/article-categories/{$id}")->assertOk();

    expect(ArticleCategory::count())->toBe(1);
});

it('caps the tag list limit at 100', function () {
    Tag::create(['tag' => 'php']);

    $this->getJson('/api/tags?limit=1')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/tags')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/tags?limit=500')->assertUnprocessable();
});

it('keeps the old article URLs working as deprecated aliases', function () {
    $article = makeArticle(['title_en' => 'Old']);

    $this->getJson('/api/top-ten-articles')
        ->assertOk()
        ->assertHeader('Deprecation', 'true')
        ->assertHeader('Link', '</api/articles/top>; rel="successor-version"');
    $this->getJson('/api/articles-by-status/published')->assertOk()->assertHeader('Deprecation', 'true');
    $this->getJson('/api/all-public-article-categories')->assertOk()->assertHeader('Deprecation', 'true');

    $this->actingAs(blogAdmin(), 'sanctum')->getJson('/api/articles')->assertOk()->assertHeader('Deprecation', 'true');
    $this->getJson('/api/dashboard/articles/search?search_content=Old')->assertOk()->assertJsonCount(1, 'data');
    $this->postJson("/api/update-article/{$article->id}", ['title_en' => 'New'])
        ->assertOk()
        ->assertHeader('Deprecation', 'true')
        ->assertJsonPath('data.title_en', 'New');
});

it('refuses to delete a category that has articles (BLOG-9)', function () {
    $article = makeArticle();

    $this->actingAs(blogAdmin(), 'sanctum')->deleteJson("/api/dashboard/article-categories/{$article->category_id}")->assertStatus(409);

    expect(Article::count())->toBe(1);
});

it('picks the random articles anew once the cached pick expires (BLOG-7)', function () {
    foreach (range(1, 12) as $i) {
        makeArticle();
    }
    $pick = fn (): array => array_column($this->getJson('/api/articles/random')->assertOk()->json('data'), 'id');

    // Three equal picks of 8 out of 12 in a row would be a one in 10^14 accident.
    $picks = collect(range(1, 3))->map(function () use ($pick) {
        $this->travel(6)->minutes();

        return implode(',', $pick());
    });

    expect($picks->unique()->count())->toBeGreaterThan(1);
});
