<?php

use App\Http\Controllers\Blog\ArticleCategoryController;
use App\Http\Controllers\Blog\ArticleCommentController;
use App\Http\Controllers\Blog\ArticleController;
use App\Http\Controllers\Blog\ArticleInteractionsController;
use App\Http\Controllers\Blog\TagController;
use App\Http\Middleware\DeprecatedRoute;
use Illuminate\Support\Facades\Route;

// Blog domain: articles, their categories and tags, reactions, comments, and the admin screens.

$statuses = 'draft|published|archived';

Route::controller(ArticleController::class)->prefix('articles')->name('articles.')->group(function () use ($statuses) {
    Route::get('/top', 'top')->name('top');
    Route::get('/latest', 'latest')->name('latest');
    Route::get('/random', 'random')->name('random');
    Route::get('/search', 'search')->name('search');
    Route::get('/by-tag', 'byTag')->name('by-tag');
    Route::get('/status/{status}', 'byStatus')->where('status', $statuses)->name('by-status');
    Route::get('/{article}', 'show')->whereNumber('article')->name('show');
});

Route::controller(ArticleCategoryController::class)->prefix('article-categories')->name('article-categories.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/public', 'publicCategories')->name('public');
    Route::get('/all', 'all')->name('all');
});

Route::get('/tags', [TagController::class, 'index'])->name('tags.index');

Route::middleware('auth:sanctum')->group(function () {
    Route::controller(ArticleInteractionsController::class)->prefix('articles/{article}/reaction')
        ->whereNumber('article')->name('articles.reaction.')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->name('update');
            Route::delete('/', 'destroy')->name('destroy');
        });

    Route::controller(ArticleCommentController::class)->group(function () {
        Route::get('/articles/{article}/comments', 'index')->whereNumber('article')->name('articles.comments.index');
        Route::post('/articles/{article}/comments', 'store')->whereNumber('article')->name('articles.comments.store');
        Route::put('/comments/{comment}', 'update')->name('comments.update');
        Route::post('/comments/{comment}/like', 'like')->name('comments.like');
        Route::delete('/comments/{comment}/like', 'unlike')->name('comments.unlike');
    });
});

Route::middleware(['auth:sanctum', 'checkAdmin'])->prefix('dashboard')->name('dashboard.')->group(function () {
    Route::controller(ArticleController::class)->prefix('articles')->name('articles.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/search', 'adminSearch')->name('search');
        Route::post('/', 'store')->name('store');
        Route::put('/{article}', 'update')->name('update');
        Route::delete('/{article}', 'destroy')->name('destroy');
    });

    Route::controller(ArticleCategoryController::class)->prefix('article-categories')->name('article-categories.')->group(function () {
        Route::get('/search', 'search')->name('search');
        Route::post('/', 'store')->name('store');
        Route::get('/{category}', 'show')->whereNumber('category')->name('show');
        Route::put('/{category}', 'update')->name('update');
        Route::delete('/{category}', 'destroy')->name('destroy');
    });
});

// Deprecated URLs. They answer exactly like the routes above, plus a Deprecation header that
// names the new URL. Remove in the final cleanup phase (docs/CLEANUP_PLAN.md).

$deprecated = fn (string $successor): string => DeprecatedRoute::ALIAS.':/api/'.$successor;

Route::controller(ArticleCategoryController::class)->group(function () use ($deprecated) {
    Route::get('/public-article-categories', 'publicCategories')->middleware($deprecated('article-categories/public'));
    Route::get('/all-article-categories', 'all')->middleware($deprecated('article-categories/all'));
    // Was a second copy of /all-article-categories.
    Route::get('/all-public-article-categories', 'all')->middleware($deprecated('article-categories/all'));
});

Route::controller(ArticleController::class)->group(function () use ($deprecated, $statuses) {
    Route::get('/top-ten-articles', 'top')->middleware($deprecated('articles/top'));
    Route::get('/last-three-articles', 'latest')->middleware($deprecated('articles/latest'));
    Route::get('/random-articles', 'random')->middleware($deprecated('articles/random'));
    Route::get('/articles-by-search', 'search')->middleware($deprecated('articles/search'));
    Route::get('/articles-by-tag', 'byTag')->middleware($deprecated('articles/by-tag'));
    Route::get('/articles-by-status/{status}', 'byStatus')->where('status', $statuses)
        ->middleware($deprecated('articles/status/{status}'));
});

Route::middleware('auth:sanctum')->group(function () use ($deprecated) {
    // These send the article as `article_id` in the body; the Form Requests accept both.
    Route::controller(ArticleInteractionsController::class)->group(function () use ($deprecated) {
        Route::post('/check-user-interaction', 'show')->middleware($deprecated('articles/{article}/reaction'));
        Route::post('/add-article-interaction', 'update')->middleware($deprecated('articles/{article}/reaction'));
        Route::post('/update-article-interaction', 'update')->middleware($deprecated('articles/{article}/reaction'));
        Route::delete('/cancel-article-interaction', 'destroy')->middleware($deprecated('articles/{article}/reaction'));
    });

    Route::controller(ArticleCommentController::class)->group(function () use ($deprecated) {
        Route::get('/article-comments', 'index')->middleware($deprecated('articles/{article}/comments'));
        Route::post('/add-comment', 'store')->middleware($deprecated('articles/{article}/comments'));
        Route::post('/update-comment/{comment}', 'update')->middleware($deprecated('comments/{comment}'));
        Route::post('/like-comment/{comment}', 'like')->middleware($deprecated('comments/{comment}/like'));
        Route::post('/unlike-comment/{comment}', 'unlike')->middleware($deprecated('comments/{comment}/like'));
    });
});

Route::middleware(['auth:sanctum', 'checkAdmin'])->group(function () use ($deprecated) {
    Route::controller(ArticleCategoryController::class)->group(function () use ($deprecated) {
        Route::post('/add-article-category', 'store')->middleware($deprecated('dashboard/article-categories'));
        Route::get('/article-category/{category}', 'show')->middleware($deprecated('dashboard/article-categories/{category}'));
        Route::post('/update-article-category/{category}', 'update')
            ->middleware($deprecated('dashboard/article-categories/{category}'));
        Route::delete('/delete-article-category/{category}', 'destroy')
            ->middleware($deprecated('dashboard/article-categories/{category}'));
        Route::post('/article-categories/search', 'search')->middleware($deprecated('dashboard/article-categories/search'));
    });

    Route::controller(ArticleController::class)->group(function () use ($deprecated) {
        Route::get('/articles', 'index')->middleware($deprecated('dashboard/articles'));
        Route::post('/get-articles-by-search', 'adminSearch')->middleware($deprecated('dashboard/articles/search'));
        Route::post('/add-article', 'store')->middleware($deprecated('dashboard/articles'));
        Route::post('/update-article/{article}', 'update')->middleware($deprecated('dashboard/articles/{article}'));
        Route::delete('/delete-article/{article}', 'destroy')->middleware($deprecated('dashboard/articles/{article}'));
    });
});
