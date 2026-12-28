<?php

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleComment;
use App\Models\ArticleInteractions;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function blogArticle(array $attributes = []): Article
{
    $category = ArticleCategory::forceCreate([
        'title_ar' => 'أخبار', 'title_en' => 'News', 'bg_color' => '#ffffff', 'icon_name' => 'news', 'image' => 'news.png',
    ]);

    return Article::forceCreate($attributes + [
        'title_ar' => 'مقال', 'title_en' => 'Article', 'content_ar' => 'نص', 'content_en' => 'Text',
        'status' => 'published', 'category_id' => $category->id, 'author_id' => User::factory()->create()->id,
    ]);
}

it('counts a view once per visitor in the hour', function () {
    $article = blogArticle();

    $this->getJson("/api/articles/{$article->id}")->assertOk();
    $this->getJson("/api/articles/{$article->id}")->assertOk();
    actingAsAccount(User::factory()->create())->getJson("/api/articles/{$article->id}")->assertOk();
    expect($article->fresh()->views)->toBe(2);

    $this->travel(61)->minutes();
    $this->getJson("/api/articles/{$article->id}")->assertOk();
    expect($article->fresh()->views)->toBe(3);
});

it('does not count an admin looking at a draft', function () {
    $article = blogArticle(['status' => 'draft']);

    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson("/api/articles/{$article->id}")->assertOk();

    expect($article->fresh()->views)->toBe(0);
});

it('stores a comment like once and counts it once', function () {
    $comment = ArticleComment::create([
        'content' => 'Nice', 'article_id' => blogArticle()->id, 'user_id' => User::factory()->create()->id,
    ]);
    $liker = User::factory()->create();

    actingAsAccount($liker)->postJson("/api/comments/{$comment->id}/like")->assertOk();
    actingAsAccount($liker)->postJson("/api/comments/{$comment->id}/like")->assertStatus(400);
    expect(DB::table('comment_likes')->count())->toBe(1)->and($comment->fresh()->likes_count)->toBe(1);

    actingAsAccount($liker)->deleteJson("/api/comments/{$comment->id}/like")->assertOk();
    actingAsAccount($liker)->deleteJson("/api/comments/{$comment->id}/like")->assertStatus(400);
    expect($comment->fresh()->likes_count)->toBe(0);
});

it('sends the reaction total under both its new and its old name', function () {
    $interactions = ArticleInteractions::create(['article_id' => blogArticle()->id, 'total_reactions' => 3]);

    expect($interactions->toArray())->toMatchArray(['total_reactions' => 3, 'totalReactions' => 3]);
});

it('answers the top articles from the cache and shows a newly published one', function () {
    $draft = blogArticle(['status' => 'draft', 'title_en' => 'Fresh']);
    $this->getJson('/api/articles/top')->assertNotFound();

    expect(queriesFor(fn () => $this->getJson('/api/articles/top')->assertNotFound()))->toBe(0);

    $draft->update(['status' => 'published']);

    $this->getJson('/api/articles/top')->assertOk()->assertJsonPath('data.0.title_en', 'Fresh');
});

it('does not mark an article as edited when it is viewed (BLOG-101)', function () {
    $article = blogArticle();

    $this->travel(1)->days();
    $this->getJson("/api/articles/{$article->id}")->assertOk();

    expect($article->fresh())->views->toBe(1)->updated_at->toEqual($article->updated_at);
});

it('does not mark a comment as edited when it is liked or unliked (BLOG-102)', function () {
    $comment = ArticleComment::create(['content' => 'Nice', 'article_id' => blogArticle()->id, 'user_id' => User::factory()->create()->id]);
    $liker = actingAsAccount(User::factory()->create());
    $this->travel(1)->days();

    $liker->postJson("/api/comments/{$comment->id}/like")->assertOk();
    expect($comment->fresh())->likes_count->toBe(1)->updated_at->toEqual($comment->updated_at);

    $liker->deleteJson("/api/comments/{$comment->id}/like")->assertOk();
    expect($comment->fresh())->likes_count->toBe(0)->updated_at->toEqual($comment->updated_at);
});
