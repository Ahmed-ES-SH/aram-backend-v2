<?php

namespace App\Services\Blog;

use App\Models\Article;
use App\Support\Auth\AccountAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Counts an article view once per visitor per hour, so reloading a page doesn't add views.
 */
class ArticleViewCounter
{
    private const WINDOW_SECONDS = 3600;

    public function record(Article $article, Request $request): void
    {
        $account = $request->user('sanctum');
        $visitor = $account ? AccountAccess::type($account).':'.$account->getKey() : 'ip:'.$request->ip();

        // add() writes only when the key is missing, so the first view in the window wins.
        if (Cache::add("article-view:{$article->id}:{$visitor}", true, self::WINDOW_SECONDS)) {
            // toBase() skips the model: a view is not an edit, so updated_at and the list caches stay as they are.
            Article::whereKey($article->id)->toBase()->increment('views');
        }
    }
}
