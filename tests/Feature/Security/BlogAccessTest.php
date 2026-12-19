<?php

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleComment;
use App\Models\Organization;
use App\Models\User;

/*
 * Who can read unpublished articles, what the comment list shows about commenters,
 * and who can like a comment.
 */

function guardedArticle(string $status): Article
{
    $category = ArticleCategory::forceCreate([
        'title_ar' => 'أخبار', 'title_en' => 'News', 'bg_color' => '#ffffff', 'icon_name' => 'news', 'image' => 'news.png',
    ]);

    return Article::forceCreate([
        'title_ar' => 'مقال', 'title_en' => 'Article', 'content_ar' => 'نص', 'content_en' => 'Text',
        'status' => $status, 'category_id' => $category->id, 'author_id' => User::factory()->create()->id,
    ]);
}

it('hides unpublished articles from everyone but admins', function (string $status) {
    $article = guardedArticle($status);

    $this->getJson("/api/articles/{$article->id}")->assertNotFound();
    $this->getJson("/api/articles-by-status/{$status}")->assertNotFound();
    actingAsAccount(User::factory()->create())->getJson("/api/articles/{$article->id}")->assertNotFound();

    $admin = User::factory()->create(['role' => 'admin']);
    actingAsAccount($admin)->getJson("/api/articles/{$article->id}")->assertOk();
    actingAsAccount($admin)->getJson("/api/articles-by-status/{$status}")->assertOk()->assertJsonCount(1, 'data');
})->with(['draft', 'archived']);

it('still shows published articles to everyone', function () {
    $article = guardedArticle('published');

    $this->getJson("/api/articles/{$article->id}")->assertOk();
    $this->getJson('/api/articles-by-status/published')->assertOk()->assertJsonCount(1, 'data');
});

it('leaves commenters\' emails out of the comment list', function () {
    $article = guardedArticle('published');
    ArticleComment::create(['content' => 'Nice', 'article_id' => $article->id, 'user_id' => User::factory()->create()->id]);

    actingAsAccount(User::factory()->create())
        ->getJson("/api/article-comments?article_id={$article->id}")
        ->assertOk()
        ->assertJsonMissingPath('data.0.user.email');
});

it('refuses comment likes from organization accounts', function () {
    $article = guardedArticle('published');
    $comment = ArticleComment::create(['content' => 'Nice', 'article_id' => $article->id, 'user_id' => User::factory()->create()->id]);

    actingAsAccount(Organization::factory()->create())->postJson("/api/comments/{$comment->id}/like")->assertForbidden();
    actingAsAccount(Organization::factory()->create())->deleteJson("/api/comments/{$comment->id}/like")->assertForbidden();

    expect($comment->likes()->count())->toBe(0);
});
