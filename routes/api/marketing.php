<?php

use App\Http\Controllers\Marketing\CouponController;
use App\Http\Controllers\Marketing\NewsletterController;
use App\Http\Controllers\Marketing\PromoterController;
use App\Http\Controllers\Marketing\PromoterRatioController;
use App\Http\Controllers\Marketing\PromoterTrackingController;
use App\Http\Controllers\Marketing\PromotionActivityController;
use Illuminate\Support\Facades\Route;

Route::get('/newsletters', [NewsletterController::class, 'index']);
Route::post('/newsletters', [NewsletterController::class, 'store']);
Route::get('/newsletters/{id}', [NewsletterController::class, 'show']);
Route::put('/newsletters/{id}', [NewsletterController::class, 'update']);
Route::delete('/newsletters/{id}', [NewsletterController::class, 'destroy']);
Route::post('/newsletters/{id}/send', [NewsletterController::class, 'send']);

//  promotion visit Routes ----------------

Route::post('/promotion-visit', [PromotionActivityController::class, 'store']);

Route::middleware(['auth:sanctum'])->group(function () {
    // Promoter Routes --

    Route::get('/get-promoter/{id}', [PromoterController::class, 'getPromoter']);
    Route::post('/check-promoter-code', [PromoterController::class, 'checkPromoterCode']);
    Route::post('/promoter/track-visit', [PromoterTrackingController::class, 'trackVisit']);

    // PromotionActivity Routes --

    Route::get('/promoter-activities', [PromotionActivityController::class, 'getPromoterActivities']);

    //  Coupons Routes ------------

    Route::get('/account-coupons', [CouponController::class, 'accountCoupons']);
    Route::post('/check-coupon', [CouponController::class, 'checkCoupon']);
    Route::post('/distribute-coupon', [CouponController::class, 'distribute']);
    Route::get('/get-coupon/{id}', [CouponController::class, 'show']);
});

Route::middleware(['auth:sanctum', 'checkAdmin'])->group(function () {
    //  Promoter Ratio Routes ----------------

    Route::get('/get-ratios', [PromoterRatioController::class, 'getRatiosRatio']);
    Route::put('/update-ratios', [PromoterRatioController::class, 'updateRatiosRatio']);

    // Promoters Routes ----------------

    Route::get('/promoter-data', [PromotionActivityController::class, 'getPromoterData']);
    Route::get('/top-promoters-data', [PromotionActivityController::class, 'getTopPromotersData']);
    Route::get('/promoter-activities-by-type', [PromotionActivityController::class, 'getActivitiesByType']);
    Route::get('/top-referred-buyers', [PromotionActivityController::class, 'getTopReferredBuyers']);

    // promoters Routes ------------

    Route::controller(PromoterController::class)->group(function () {
        Route::get('/promoters', 'index');
        Route::post('/search-for-promoter', 'searchForPromoters');
        Route::post('/add-promoter', 'addPromoter');
        Route::post('/update-promoter/{promoter}', 'updatePromoter');
        Route::delete('/delete-promoter/{id}', 'deletePromoter');
    });

    //  Coupons Routes ------------

    Route::controller(CouponController::class)->group(function () {
        Route::get('/dashboard/coupons', 'index');
        Route::get('/dashboard/active-coupons', 'activeCoupons');
        Route::post('/dashboard/add-coupon', 'store');
        Route::post('/dashboard/send-coupon', 'sendCoupon');
        Route::post('/dashboard/update-coupon/{id}', 'update');
        Route::delete('/dashboard/delete-coupon/{id}', 'destroy');
    });
});
