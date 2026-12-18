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

    actingAsAccount($reader)->postJson("/api/like-comment/{$comment->id}")->assertOk();
    expect($comment->refresh()->likes_count)->toBe(1);

    actingAsAccount($reader)->postJson("/api/unlike-comment/{$comment->id}")->assertOk();
    expect($comment->refresh()->likes_count)->toBe(0);
});
