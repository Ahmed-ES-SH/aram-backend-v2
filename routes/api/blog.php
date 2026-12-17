<?php

use App\Http\Controllers\Blog\ArticleCategoryController;
use App\Http\Controllers\Blog\ArticleCommentController;
use App\Http\Controllers\Blog\ArticleController;
use App\Http\Controllers\Blog\ArticleInteractionsController;
use App\Http\Controllers\Blog\TagController;
use Illuminate\Support\Facades\Route;

//  Articles Categories Routes ------------

Route::get('/public-article-categories', [ArticleCategoryController::class, 'publicCategories']);
Route::get('/all-public-article-categories', [ArticleCategoryController::class, 'allpublicCategories']);
Route::get('/article-categories', [ArticleCategoryController::class, 'index']);
Route::get('/all-article-categories', [ArticleCategoryController::class, 'allCategories']);

//  Articles  Routes ------------

Route::get('/top-ten-articles', [ArticleController::class, 'topTenArticlesByViews']);
Route::get('/last-three-articles', [ArticleController::class, 'getLastThree']);
Route::get('/articles-by-search', [ArticleController::class, 'getPublishedArticlesBySearch']);
Route::get('/articles-by-status/{status}', [ArticleController::class, 'getArticlesByStatus']);
Route::get('/articles-by-tag', [ArticleController::class, 'getArticlesByTag']);
Route::get('/articles/{id}', [ArticleController::class, 'show']);
Route::get('/random-articles', [ArticleController::class, 'getRandomArticles']);

//  Tags  Routes ------------

Route::get('/tags', [TagController::class, 'index']);

Route::middleware(['auth:sanctum'])->group(function () {
    //  Article Interactions Routes -------------

    Route::post('/check-user-interaction', [ArticleInteractionsController::class, 'checkUserInteraction']);
    Route::post('/add-article-interaction', [ArticleInteractionsController::class, 'addInterAction']);
    Route::post('/update-article-interaction', [ArticleInteractionsController::class, 'updateInteraction']);
    Route::delete('/cancel-article-interaction', [ArticleInteractionsController::class, 'removeInteraction']);

    //  Article Comments Routes -----------------

    Route::controller(ArticleCommentController::class)->group(function () {
        Route::get('/article-comments', 'ArticleComments');
        Route::post('/add-comment', 'store');
        Route::post('/update-comment/{id}', 'updateComment');
        Route::post('/like-comment/{id}', 'likeComment');
        Route::post('/unlike-comment/{id}', 'unlikeComment');
    });
});

Route::middleware(['auth:sanctum', 'checkAdmin'])->group(function () {
    // Articles Categories Routes ------------

    Route::controller(ArticleCategoryController::class)->group(function () {
        Route::post('/add-article-category', 'store');
        Route::get('/article-category/{id}', 'show');
        Route::post('/update-article-category/{id}', 'update');
        Route::delete('/delete-article-category/{id}', 'destroy');
        Route::post('/article-categories/search', 'search');
    });

    // Articles  Routes ----------------------

    Route::controller(ArticleController::class)->group(function () {
        Route::get('/articles', 'index');
        Route::post('/get-articles-by-search', 'getArticlesBySearch');
        Route::post('/add-article', 'store');
        Route::post('/update-article/{id}', 'update');
        Route::delete('/delete-article/{id}', 'destroy');
    });
});
