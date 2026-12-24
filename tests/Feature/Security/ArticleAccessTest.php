<?php

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleComment;
use App\Models\Organization;
use App\Models\User;
use App\Models\UserArticleInteraction;

function article(): Article
{
    $category = ArticleCategory::forceCreate([
        'title_ar' => 'أخبار', 'title_en' => 'News', 'bg_color' => '#ffffff', 'icon_name' => 'news', 'image' => 'news.png',
    ]);

    return Article::forceCreate([
        'title_ar' => 'مقال', 'title_en' => 'Article', 'content_ar' => 'نص', 'content_en' => 'Text',
        'category_id' => $category->id, 'author_id' => User::factory()->create()->id,
    ]);
}

it('records an article reaction for the caller, whatever user the request names', function () {
    [$caller, $impersonated] = User::factory()->count(2)->create();
    // Only published articles take reactions.
    $article = article();
    $article->forceFill(['status' => 'published'])->save();

    actingAsAccount($caller)->postJson('/api/add-article-interaction', [
        'article_id' => $article->id, 'interaction_type' => 'like', 'user_id' => $impersonated->id,
    ])->assertSuccessful();

    expect(UserArticleInteraction::sole()->user_id)->toBe($caller->id);
});

it('refuses article reactions from organization accounts', function () {
    actingAsAccount(Organization::factory()->create())->postJson('/api/add-article-interaction', [
        'article_id' => article()->id, 'interaction_type' => 'like',
    ])->assertForbidden();

    expect(UserArticleInteraction::count())->toBe(0);
});

it('records a comment for the caller, whatever user the request names', function () {
    [$caller, $impersonated] = User::factory()->count(2)->create();
    // Only published articles take comments.
    $article = article();
    $article->forceFill(['status' => 'published'])->save();

    actingAsAccount($caller)->postJson('/api/add-comment', [
        'article_id' => $article->id, 'content' => 'Nice read', 'user_id' => $impersonated->id,
    ])->assertCreated();

    expect(ArticleComment::sole()->user_id)->toBe($caller->id);
});
