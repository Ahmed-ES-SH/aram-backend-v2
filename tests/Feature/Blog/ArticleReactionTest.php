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
    expect(ArticleInteractions::sole()->only('likes', 'total_reactions'))->toBe(['likes' => 1, 'total_reactions' => 1]);

    // Changing the reaction moves the count between types; the total stays the same.
    actingAsAccount($user)->putJson("/api/articles/{$article->id}/reaction", ['interaction_type' => 'love'])
        ->assertOk();
    expect(ArticleInteractions::sole()->only('likes', 'loves', 'total_reactions'))
        ->toBe(['likes' => 0, 'loves' => 1, 'total_reactions' => 1]);

    actingAsAccount($user)->deleteJson("/api/articles/{$article->id}/reaction")->assertOk();
    expect(ArticleInteractions::sole()->only('loves', 'total_reactions'))->toBe(['loves' => 0, 'total_reactions' => 0]);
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

it('returns every counter on the first reaction (BLOG-1)', function () {
    $article = reactionArticle();

    actingAsAccount(User::factory()->create())->putJson("/api/articles/{$article->id}/reaction", ['interaction_type' => 'like'])
        ->assertCreated()
        ->assertJson(['data' => ['likes' => 1, 'loves' => 0, 'dislikes' => 0, 'laughters' => 0, 'total_reactions' => 1]]);
});

it('takes reactions on published articles only, and lets a reader take one back later (BLOG-2)', function () {
    $article = reactionArticle();
    $url = "/api/articles/{$article->id}/reaction";
    $user = User::factory()->create();
    actingAsAccount($user)->putJson($url, ['interaction_type' => 'like'])->assertCreated();
    $article->update(['status' => 'draft']);

    actingAsAccount($user)->putJson($url, ['interaction_type' => 'love'])->assertUnprocessable();
    actingAsAccount($user)->deleteJson($url)->assertOk();
});
