<?php

use App\Http\Controllers\Cards\CardCategoryController;
use App\Http\Controllers\Cards\CardController;
use App\Http\Controllers\Cards\OwnedCardController;
use Illuminate\Support\Facades\Route;

//  Services Routes ------------

//  Card Categories Routes ----------------

Route::get('/public-card-categories', [CardCategoryController::class, 'publicCategories']);
Route::get('/card-categories-by-state', [CardCategoryController::class, 'activeCategories']);
Route::get('/all-card-categories', [CardCategoryController::class, 'AllCategories']);
Route::get('/all-card-public-categories', [CardCategoryController::class, 'AllPublicCategories']);
Route::get('/card-categories', [CardCategoryController::class, 'index']);

//  Cards Routes --------------------------

Route::controller(CardController::class)->group(function () {
    Route::get('/public-cards', 'publicCards');
    Route::get('/eight-public-cards', 'EightCards');
    Route::get('/get-card/{id}', 'show');
});

Route::middleware(['auth:sanctum'])->group(function () {
    // Owned Cards Routes ----

    Route::get('/cards-account', [OwnedCardController::class, 'getAccountCards']);
});

Route::middleware(['auth:sanctum', 'checkAdmin'])->group(function () {
    //  Cards Routes --------------------------

    Route::controller(CardController::class)->group(function () {
        Route::get('/dashboard/cards', 'index');
        Route::post('/dashboard/add-card', 'store');
        Route::post('/dashboard/update-card/{id}', 'update');
        Route::delete('/dashboard/delete-card/{id}', 'destroy');
    });

    // Card Categories Routes ----------------

    Route::controller(CardCategoryController::class)->group(function () {
        Route::post('/add-card-category', 'store');
        Route::post('/card-categories/search', 'search');
        Route::get('/card-category/{id}', 'show');
        Route::post('/update-card-category/{id}', 'update');
        Route::post('/update-card-category-state/{id}', 'updateState');
        Route::delete('/delete-card-category/{id}', 'destroy');
    });
});
