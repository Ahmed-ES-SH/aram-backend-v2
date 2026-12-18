<?php

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleInteractions;
use App\Models\User;

/*
 * Article reactions: one reaction per user and article, with running counts on the
 * article's interactions row.
 */

function reactionArticle(): Article
{
    $category = ArticleCategory::forceCreate([
        'title_ar' => 'أخبار', 'title_en' => 'News', 'bg_color' => '#ffffff', 'icon_name' => 'news', 'image' => 'news.png',
    ]);

    return Article::forceCreate([
        'title_ar' => 'مقال', 'title_en' => 'Article', 'content_ar' => 'نص', 'content_en' => 'Text',
        'status' => 'published', 'category_id' => $category->id, 'author_id' => User::factory()->create()->id,
    ]);
}

it('keeps the total reaction count in step with the reactions', function () {
    $article = reactionArticle();
    $user = User::factory()->create();
    $body = ['article_id' => $article->id];

    actingAsAccount($user)->postJson('/api/add-article-interaction', $body + ['interaction_type' => 'like'])
        ->assertSuccessful();
    expect(ArticleInteractions::sole()->only('likes', 'totalReactions'))->toBe(['likes' => 1, 'totalReactions' => 1]);

    // Changing the reaction moves the count between types; the total stays the same.
    actingAsAccount($user)->postJson('/api/update-article-interaction', $body + ['interaction_type' => 'love'])
        ->assertOk();
    expect(ArticleInteractions::sole()->only('likes', 'loves', 'totalReactions'))
        ->toBe(['likes' => 0, 'loves' => 1, 'totalReactions' => 1]);

    actingAsAccount($user)->deleteJson('/api/cancel-article-interaction', $body)->assertOk();
    expect(ArticleInteractions::sole()->only('loves', 'totalReactions'))->toBe(['loves' => 0, 'totalReactions' => 0]);
});

it('reads, sets and removes the caller\'s reaction at the new URLs', function () {
    $article = reactionArticle();
    $user = User::factory()->create();
    $url = "/api/articles/{$article->id}/reaction";

    actingAsAccount($user)->getJson($url)->assertOk()->assertJsonPath('data.interaction_type', null);
    actingAsAccount($user)->putJson($url, ['interaction_type' => 'like'])->assertCreated();
    actingAsAccount($user)->putJson($url, ['interaction_type' => 'like'])->assertStatus(400);
    actingAsAccount($user)->putJson($url, ['interaction_type' => 'laughter'])->assertOk()->assertJsonPath('data.laughters', 1);
    actingAsAccount($user)->getJson($url)->assertOk()->assertJsonPath('data.interaction_type', 'laughter');
    actingAsAccount($user)->deleteJson($url)->assertOk();
    actingAsAccount($user)->deleteJson($url)->assertNotFound();
    actingAsAccount($user)->putJson($url, ['interaction_type' => 'shrug'])->assertUnprocessable();
});
