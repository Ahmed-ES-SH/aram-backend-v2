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
