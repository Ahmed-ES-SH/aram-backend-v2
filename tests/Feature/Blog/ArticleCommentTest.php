<?php

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleComment;
use App\Models\User;

/*
 * Article comments and comment likes.
 */

function commentsArticle(): Article
{
    $category = ArticleCategory::forceCreate([
        'title_ar' => 'أخبار', 'title_en' => 'News', 'bg_color' => '#ffffff', 'icon_name' => 'news', 'image' => 'news.png',
    ]);

    return Article::forceCreate([
        'title_ar' => 'مقال', 'title_en' => 'Article', 'content_ar' => 'نص', 'content_en' => 'Text',
        'status' => 'published', 'category_id' => $category->id, 'author_id' => User::factory()->create()->id,
    ]);
}

function makeArticleComment(array $attributes = []): ArticleComment
{
    return ArticleComment::create($attributes + [
        'content' => 'Nice read',
        'article_id' => commentsArticle()->id,
        'user_id' => User::factory()->create()->id,
    ]);
}

it('keeps the comment like count in step with the likes', function () {
    $comment = makeArticleComment();
    $reader = User::factory()->create();

    actingAsAccount($reader)->postJson("/api/comments/{$comment->id}/like")->assertOk();
    expect($comment->refresh()->likes_count)->toBe(1);

    actingAsAccount($reader)->deleteJson("/api/comments/{$comment->id}/like")->assertOk();
    expect($comment->refresh()->likes_count)->toBe(0);
});

it('lists and adds comments at the new URLs', function () {
    $article = commentsArticle();
    $user = User::factory()->create();

    actingAsAccount($user)->getJson("/api/articles/{$article->id}/comments")->assertNotFound();
    actingAsAccount($user)->postJson("/api/articles/{$article->id}/comments", ['content' => 'First'])->assertCreated();
    actingAsAccount($user)->getJson("/api/articles/{$article->id}/comments")->assertOk()->assertJsonCount(1, 'data');
});

it('lets only the author edit a comment', function () {
    $comment = makeArticleComment();

    actingAsAccount(User::factory()->create())->putJson("/api/comments/{$comment->id}", ['content' => 'Hijacked'])
        ->assertForbidden();
    actingAsAccount($comment->user)->putJson("/api/comments/{$comment->id}", ['content' => 'Edited'])
        ->assertOk()
        ->assertJsonPath('data.content', 'Edited');
    actingAsAccount($comment->user)->putJson('/api/comments/999999', ['content' => 'Edited'])->assertNotFound();
});

it('likes and unlikes a comment at the new URLs', function () {
    $comment = makeArticleComment();
    $reader = User::factory()->create();

    actingAsAccount($reader)->postJson("/api/comments/{$comment->id}/like")->assertOk();
    actingAsAccount($reader)->postJson("/api/comments/{$comment->id}/like")->assertStatus(400);
    actingAsAccount($reader)->deleteJson("/api/comments/{$comment->id}/like")->assertOk();
    expect($comment->refresh()->likes_count)->toBe(0);
});

it('answers a new comment in the shape of the list (BLOG-3)', function () {
    $article = commentsArticle();
    $user = User::factory()->create();

    $created = actingAsAccount($user)->postJson("/api/articles/{$article->id}/comments", ['content' => 'First'])
        ->assertCreated()->json('data');
    $listed = actingAsAccount($user)->getJson("/api/articles/{$article->id}/comments")->json('data.0');

    expect($created)->toEqual($listed)->and($created['article_id'])->toBe($article->id);
});

it('takes a comment of up to 500 characters, new or edited (BLOG-4)', function (int $length, int $created, int $edited) {
    $comment = makeArticleComment();
    $body = ['content' => str_repeat('a', $length)];

    actingAsAccount($comment->user)->postJson("/api/articles/{$comment->article_id}/comments", $body)->assertStatus($created);
    actingAsAccount($comment->user)->putJson("/api/comments/{$comment->id}", $body)->assertStatus($edited);
})->with([[500, 201, 200], [501, 422, 422]]);

it('hides comments on unpublished articles from likes, except for admins (BLOG-2)', function (string $role, int $status) {
    $comment = makeArticleComment();
    $comment->article->update(['status' => 'archived']);

    actingAsAccount(User::factory()->create(['role' => $role]))->postJson("/api/comments/{$comment->id}/like")->assertStatus($status);
})->with([['user', 404], ['admin', 200]]);

it('answers a repeated like with a message in the language of the request (BLOG-6)', function () {
    $comment = makeArticleComment();
    $reader = User::factory()->create();
    actingAsAccount($reader)->postJson("/api/comments/{$comment->id}/like")->assertOk();

    actingAsAccount($reader)->postJson("/api/comments/{$comment->id}/like", [], ['Accept-Language' => 'ar'])
        ->assertStatus(400)->assertJsonPath('message', 'لقد سجلت إعجابك بهذا التعليق من قبل.');
});
