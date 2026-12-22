<?php

use App\Http\Controllers\Marketing\CouponController;
use App\Http\Controllers\Marketing\NewsletterController;
use App\Http\Controllers\Marketing\PromoterController;
use App\Http\Controllers\Marketing\PromoterRatioController;
use App\Http\Controllers\Marketing\PromoterTrackingController;
use App\Http\Controllers\Marketing\PromotionActivityController;
use App\Http\Middleware\DeprecatedRoute;
use Illuminate\Support\Facades\Route;

// Marketing domain: promoters and their referral activity, coupons, newsletters and commission ratios.

Route::post('/promotion-activities', [PromotionActivityController::class, 'store'])->middleware('throttle:promoter-visits')->name('promotion-activities.store');

Route::middleware('auth:sanctum')->group(function () {
    Route::controller(PromoterController::class)->prefix('promoters')->name('promoters.')->group(function () {
        Route::post('/check-code', 'checkCode')->name('check-code');
        Route::get('/{accountId}', 'show')->whereNumber('accountId')->name('show');
    });

    Route::post('/promoters/track-visit', PromoterTrackingController::class)->middleware('throttle:promoter-visits')->name('promoters.track-visit');
    Route::get('/promoters/me/activities', [PromotionActivityController::class, 'mine'])->name('promoters.me.activities');

    Route::controller(CouponController::class)->prefix('coupons')->name('coupons.')->group(function () {
        Route::get('/account', 'forAccount')->name('account');
        Route::post('/check', 'check')->name('check');
        Route::post('/distribute', 'distribute')->name('distribute');
        Route::get('/{coupon}', 'show')->whereNumber('coupon')->name('show');
    });
});

Route::middleware(['auth:sanctum', 'checkAdmin', 'throttle:admin'])->prefix('dashboard')->name('dashboard.')->group(function () {
    Route::controller(NewsletterController::class)->prefix('newsletters')->name('newsletters.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{newsletter}', 'show')->whereNumber('newsletter')->name('show');
        Route::put('/{newsletter}', 'update')->whereNumber('newsletter')->name('update');
        Route::delete('/{newsletter}', 'destroy')->whereNumber('newsletter')->name('destroy');
        Route::post('/{newsletter}/send', 'send')->whereNumber('newsletter')->name('send');
    });

    Route::controller(PromoterRatioController::class)->prefix('promoter-ratios')->name('promoter-ratios.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->name('update');
    });

    Route::controller(PromotionActivityController::class)->prefix('promoters')->name('promoters.')->group(function () {
        Route::get('/top', 'topPromoters')->name('top');
        Route::get('/activities', 'forPromoter')->name('activities');
        Route::get('/activities-by-type', 'byType')->name('activities-by-type');
        Route::get('/top-buyers', 'topBuyers')->name('top-buyers');
    });

    Route::controller(PromoterController::class)->prefix('promoters')->name('promoters.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/search', 'search')->name('search');
        Route::post('/', 'store')->name('store');
        Route::put('/{promoter}', 'update')->whereNumber('promoter')->name('update');
        Route::delete('/{promoter}', 'destroy')->whereNumber('promoter')->name('destroy');
    });

    Route::controller(CouponController::class)->prefix('coupons')->name('coupons.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/active', 'active')->name('active');
        Route::post('/', 'store')->name('store');
        Route::post('/send', 'send')->name('send');
        Route::put('/{coupon}', 'update')->whereNumber('coupon')->name('update');
        Route::delete('/{coupon}', 'destroy')->whereNumber('coupon')->name('destroy');
    });
});

// Deprecated aliases of the routes above, kept until the clients move. Removed in Phase 11.

$deprecated = fn (string $successor): string => DeprecatedRoute::ALIAS.':/api/'.$successor;

Route::post('/promotion-visit', [PromotionActivityController::class, 'store'])->middleware(['throttle:promoter-visits', $deprecated('promotion-activities')]);

Route::middleware('auth:sanctum')->group(function () use ($deprecated) {
    Route::get('/get-promoter/{accountId}', [PromoterController::class, 'show'])->middleware($deprecated('promoters/{accountId}'));
    Route::post('/check-promoter-code', [PromoterController::class, 'checkCode'])->middleware($deprecated('promoters/check-code'));
    Route::get('/promoter-activities', [PromotionActivityController::class, 'mine'])->middleware($deprecated('promoters/me/activities'));

    Route::controller(CouponController::class)->group(function () use ($deprecated) {
        Route::get('/account-coupons', 'forAccount')->middleware($deprecated('coupons/account'));
        Route::post('/check-coupon', 'check')->middleware($deprecated('coupons/check'));
        Route::post('/distribute-coupon', 'distribute')->middleware($deprecated('coupons/distribute'));
        Route::get('/get-coupon/{coupon}', 'show')->middleware($deprecated('coupons/{coupon}'));
    });
});

Route::middleware(['auth:sanctum', 'checkAdmin', 'throttle:admin'])->group(function () use ($deprecated) {
    Route::controller(NewsletterController::class)->group(function () use ($deprecated) {
        Route::get('/newsletters', 'index')->middleware($deprecated('dashboard/newsletters'));
        Route::post('/newsletters', 'store')->middleware($deprecated('dashboard/newsletters'));
        Route::get('/newsletters/{newsletter}', 'show')->middleware($deprecated('dashboard/newsletters/{newsletter}'));
        Route::put('/newsletters/{newsletter}', 'update')->middleware($deprecated('dashboard/newsletters/{newsletter}'));
        Route::delete('/newsletters/{newsletter}', 'destroy')->middleware($deprecated('dashboard/newsletters/{newsletter}'));
        Route::post('/newsletters/{newsletter}/send', 'send')->middleware($deprecated('dashboard/newsletters/{newsletter}/send'));
    });

    Route::get('/get-ratios', [PromoterRatioController::class, 'show'])->middleware($deprecated('dashboard/promoter-ratios'));
    Route::put('/update-ratios', [PromoterRatioController::class, 'update'])->middleware($deprecated('dashboard/promoter-ratios'));

    Route::controller(PromotionActivityController::class)->group(function () use ($deprecated) {
        Route::get('/promoter-data', 'forPromoter')->middleware($deprecated('dashboard/promoters/activities'));
        Route::get('/top-promoters-data', 'topPromoters')->middleware($deprecated('dashboard/promoters/top'));
        Route::get('/promoter-activities-by-type', 'byType')->middleware($deprecated('dashboard/promoters/activities-by-type'));
        Route::get('/top-referred-buyers', 'topBuyers')->middleware($deprecated('dashboard/promoters/top-buyers'));
    });

    Route::controller(PromoterController::class)->group(function () use ($deprecated) {
        Route::get('/promoters', 'index')->middleware($deprecated('dashboard/promoters'));
        Route::post('/search-for-promoter', 'search')->middleware($deprecated('dashboard/promoters/search'));
        Route::post('/add-promoter', 'store')->middleware($deprecated('dashboard/promoters'));
        Route::post('/update-promoter/{promoter}', 'update')->middleware($deprecated('dashboard/promoters/{promoter}'));
        Route::delete('/delete-promoter/{promoter}', 'destroy')->middleware($deprecated('dashboard/promoters/{promoter}'));
    });

    Route::controller(CouponController::class)->group(function () use ($deprecated) {
        Route::get('/dashboard/active-coupons', 'active')->middleware($deprecated('dashboard/coupons/active'));
        Route::post('/dashboard/add-coupon', 'store')->middleware($deprecated('dashboard/coupons'));
        Route::post('/dashboard/send-coupon', 'send')->middleware($deprecated('dashboard/coupons/send'));
        Route::post('/dashboard/update-coupon/{coupon}', 'update')->middleware($deprecated('dashboard/coupons/{coupon}'));
        Route::delete('/dashboard/delete-coupon/{coupon}', 'destroy')->middleware($deprecated('dashboard/coupons/{coupon}'));
    });
});
