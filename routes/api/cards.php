<?php

use App\Http\Controllers\Cards\CardCategoryController;
use App\Http\Controllers\Cards\CardController;
use App\Http\Controllers\Cards\OwnedCardController;
use App\Http\Middleware\DeprecatedRoute;
use Illuminate\Support\Facades\Route;

// Cards domain: the public card catalogue, the cards an account owns, and the admin screens.

Route::controller(CardController::class)->prefix('cards')->name('cards.')->group(function () {
    Route::get('/', 'publicCards')->name('index');
    Route::get('/featured', 'featured')->name('featured');
    Route::get('/{card}', 'show')->whereNumber('card')->name('show');
});

Route::controller(CardCategoryController::class)->prefix('card-categories')->name('card-categories.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/public', 'publicCategories')->name('public');
    Route::get('/all', 'all')->name('all');
});

Route::get('/owned-cards', [OwnedCardController::class, 'index'])
    ->middleware('auth:sanctum')
    ->name('owned-cards.index');

Route::middleware(['auth:sanctum', 'checkAdmin'])->prefix('dashboard')->name('dashboard.')->group(function () {
    Route::controller(CardController::class)->prefix('cards')->name('cards.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{card}', 'update')->name('update');
        Route::delete('/{card}', 'destroy')->name('destroy');
    });

    Route::controller(CardCategoryController::class)->prefix('card-categories')->name('card-categories.')->group(function () {
        Route::get('/search', 'search')->name('search');
        Route::post('/', 'store')->name('store');
        Route::get('/{category}', 'show')->whereNumber('category')->name('show');
        Route::put('/{category}', 'update')->name('update');
        Route::patch('/{category}/state', 'updateState')->name('state');
        Route::delete('/{category}', 'destroy')->name('destroy');
    });
});

// Deprecated URLs. They answer exactly like the routes above, plus a Deprecation header that
// names the new URL. Remove in the final cleanup phase (docs/CLEANUP_PLAN.md).

$deprecated = fn (string $successor): string => DeprecatedRoute::ALIAS.':/api/'.$successor;

Route::controller(CardController::class)->group(function () use ($deprecated) {
    Route::get('/public-cards', 'publicCards')->middleware($deprecated('cards'));
    Route::get('/eight-public-cards', 'featured')->middleware($deprecated('cards/featured'));
    Route::get('/get-card/{card}', 'show')->middleware($deprecated('cards/{card}'));
});

Route::controller(CardCategoryController::class)->group(function () use ($deprecated) {
    Route::get('/public-card-categories', 'publicCategories')->middleware($deprecated('card-categories/public'));
    // Sends the filter as `state`; ListCardCategoriesRequest maps it to `is_active`.
    Route::get('/card-categories-by-state', 'index')->middleware($deprecated('card-categories'));
    Route::get('/all-card-categories', 'all')->middleware($deprecated('card-categories/all'));
    // Was a second copy of /all-card-categories.
    Route::get('/all-card-public-categories', 'all')->middleware($deprecated('card-categories/all'));
});

Route::get('/cards-account', [OwnedCardController::class, 'index'])
    ->middleware(['auth:sanctum', $deprecated('owned-cards')]);

Route::middleware(['auth:sanctum', 'checkAdmin'])->group(function () use ($deprecated) {
    Route::controller(CardController::class)->prefix('dashboard')->group(function () use ($deprecated) {
        Route::post('/add-card', 'store')->middleware($deprecated('dashboard/cards'));
        Route::post('/update-card/{card}', 'update')->middleware($deprecated('dashboard/cards/{card}'));
        Route::delete('/delete-card/{card}', 'destroy')->middleware($deprecated('dashboard/cards/{card}'));
    });

    Route::controller(CardCategoryController::class)->group(function () use ($deprecated) {
        Route::post('/add-card-category', 'store')->middleware($deprecated('dashboard/card-categories'));
        Route::post('/card-categories/search', 'search')->middleware($deprecated('dashboard/card-categories/search'));
        Route::get('/card-category/{category}', 'show')->middleware($deprecated('dashboard/card-categories/{category}'));
        Route::post('/update-card-category/{category}', 'update')->middleware($deprecated('dashboard/card-categories/{category}'));
        Route::post('/update-card-category-state/{category}', 'updateState')
            ->middleware($deprecated('dashboard/card-categories/{category}/state'));
        Route::delete('/delete-card-category/{category}', 'destroy')
            ->middleware($deprecated('dashboard/card-categories/{category}'));
    });
});
