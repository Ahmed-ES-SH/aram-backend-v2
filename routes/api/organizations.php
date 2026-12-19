<?php

use App\Http\Controllers\Organizations\AppointmentController;
use App\Http\Controllers\Organizations\OfferController;
use App\Http\Controllers\Organizations\OrganizationController;
use App\Http\Controllers\Organizations\OrganizationPrivacyPolicyController;
use App\Http\Controllers\Organizations\OrganizationReviewController;
use App\Http\Controllers\Organizations\OrganizationTermsConditionController;
use App\Http\Controllers\Organizations\ReviewLikesCheckController;
use App\Http\Middleware\DeprecatedRoute;
use Illuminate\Support\Facades\Route;

// Organizations domain: organizations and their sign-up, appointments, offers, reviews, and the
// terms and privacy policy points organizations agree to.

Route::controller(OrganizationController::class)->prefix('organizations')->name('organizations.')->group(function () {
    Route::get('/', 'publicIndex')->name('index');
    Route::get('/top', 'top')->name('top');
    Route::get('/active', 'active')->name('active');
    Route::get('/options', 'publicOptions')->name('options');
    Route::get('/ids', 'publicIds')->name('ids');
    Route::get('/count', 'count')->name('count');
    Route::get('/without-working-hours', 'withoutWorkingHours')->name('without-working-hours');
    Route::get('/locations', 'locations')->name('locations');
    Route::post('/sign-up', 'signUp')->name('sign-up');
    Route::post('/email-check', 'checkEmail')->name('email-check');
    Route::get('/{organization}', 'show')->whereNumber('organization')->name('show');
    Route::get('/{organization}/categories', 'categories')->whereNumber('organization')->name('categories');
    Route::get('/{organization}/working-hours', 'workingHours')->whereNumber('organization')->name('working-hours');
});

Route::controller(AppointmentController::class)->prefix('organizations/{organization}')->whereNumber('organization')->name('organizations.')->group(function () {
    Route::get('/available-times', 'availableTimes')->name('available-times');
    Route::get('/all-times', 'allTimes')->name('all-times');
    Route::get('/booked-times', 'calendar')->name('booked-times');
});

Route::get('/organizations/{organization}/reviews', [OrganizationReviewController::class, 'forOrganization'])
    ->whereNumber('organization')->name('organizations.reviews.index');
Route::get('/organizations/{organization}/reviews/summary', [OrganizationReviewController::class, 'summary'])
    ->whereNumber('organization')->name('organizations.reviews.summary');
Route::get('/organizations/{organization}/review-likes/{userId}', [ReviewLikesCheckController::class, 'likedByUser'])
    ->whereNumber(['organization', 'userId'])->name('organizations.review-likes');
Route::get('/organizations/{organization}/offers', [OfferController::class, 'forOrganization'])
    ->whereNumber('organization')->name('organizations.offers.active');

Route::get('/offers', [OfferController::class, 'publicIndex'])->name('offers.index');
Route::get('/organization-terms', [OrganizationTermsConditionController::class, 'index'])->name('organization-terms.index');
Route::get('/organization-policies', [OrganizationPrivacyPolicyController::class, 'index'])->name('organization-policies.index');

Route::middleware('auth:sanctum')->group(function () {
    Route::controller(OrganizationController::class)->prefix('organizations/{organization}')->whereNumber('organization')->name('organizations.')->group(function () {
        Route::put('/', 'update')->name('update');
        Route::delete('/', 'destroy')->name('destroy');
        Route::post('/password-check', 'checkPassword')->name('password-check');
    });

    Route::controller(AppointmentController::class)->group(function () {
        Route::post('/organizations/{organization}/appointments', 'store')->whereNumber('organization')->name('organizations.appointments.store');
        Route::post('/organizations/{organization}/blocked-times', 'blockTimes')->whereNumber('organization')->name('organizations.blocked-times.store');
        Route::post('/organizations/{organization}/appointments/{appointment}/response', 'respond')
            ->whereNumber(['organization', 'appointment'])->name('organizations.appointments.respond');
        Route::get('/accounts/{type}/{id}/appointments', 'index')->whereIn('type', ['user', 'organization'])->whereNumber('id')->name('accounts.appointments');
        Route::post('/appointments/{appointment}/cancel', 'cancel')->whereNumber('appointment')->name('appointments.cancel');
        Route::delete('/appointments/{appointment}', 'destroy')->whereNumber('appointment')->name('appointments.destroy');
    });

    Route::get('/organizations/{organization}/offers/all', [OfferController::class, 'allForOrganization'])
        ->whereNumber('organization')->name('organizations.offers.all');
    Route::post('/offers', [OfferController::class, 'store'])->name('offers.store');
    Route::get('/offers/{offer}', [OfferController::class, 'show'])->whereNumber('offer')->name('offers.show');

    Route::post('/organization-reviews', [OrganizationReviewController::class, 'store'])->name('organization-reviews.store');
    Route::delete('/organization-reviews/{review}', [OrganizationReviewController::class, 'destroy'])->whereNumber('review')->name('organization-reviews.destroy');
    Route::post('/organization-reviews/{review}/likes', [ReviewLikesCheckController::class, 'store'])->whereNumber('review')->name('organization-reviews.likes.store');
    Route::delete('/organization-reviews/{review}/likes', [ReviewLikesCheckController::class, 'destroy'])->whereNumber('review')->name('organization-reviews.likes.destroy');
});

Route::middleware(['auth:sanctum', 'checkAdmin'])->prefix('dashboard')->name('dashboard.')->group(function () {
    Route::controller(OrganizationController::class)->prefix('organizations')->name('organizations.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/table', 'table')->name('table');
        Route::get('/ids', 'ids')->name('ids');
        Route::get('/options', 'options')->name('options');
    });

    Route::controller(OfferController::class)->prefix('offers')->name('offers.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/{offer}', 'update')->whereNumber('offer')->name('update');
        Route::patch('/{offer}/status', 'updateStatus')->whereNumber('offer')->name('status');
        Route::delete('/{offer}', 'destroy')->whereNumber('offer')->name('destroy');
    });

    Route::controller(OrganizationPrivacyPolicyController::class)->prefix('organization-policies')->name('organization-policies.')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::put('/{policy}', 'update')->whereNumber('policy')->name('update');
        Route::delete('/{policy}', 'destroy')->whereNumber('policy')->name('destroy');
    });

    Route::controller(OrganizationTermsConditionController::class)->prefix('organization-terms')->name('organization-terms.')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::put('/{term}', 'update')->whereNumber('term')->name('update');
        Route::delete('/{term}', 'destroy')->whereNumber('term')->name('destroy');
    });
});

// Deprecated URLs. They answer exactly like the routes above, plus a Deprecation header that
// names the new URL. Remove in the final cleanup phase (docs/CLEANUP_PLAN.md).

$deprecated = fn (string $successor): string => DeprecatedRoute::ALIAS.':/api/'.$successor;

Route::controller(OrganizationController::class)->group(function () use ($deprecated) {
    Route::get('/public-organizations', 'publicIndex')->middleware($deprecated('organizations'));
    Route::get('/categories-for-org/{organization}', 'categories')->whereNumber('organization')->middleware($deprecated('organizations/{organization}/categories'));
    Route::get('/top-public-organizations', 'top')->middleware($deprecated('organizations/top'));
    Route::get('/public-organizations-with-selected-data', 'publicOptions')->middleware($deprecated('organizations/options'));
    Route::get('/get-public-organizations-ids', 'publicIds')->middleware($deprecated('organizations/ids'));
    Route::get('/active-organizations', 'active')->middleware($deprecated('organizations/active'));
    Route::get('/organizations-count', 'count')->middleware($deprecated('organizations/count'));
    Route::get('/organization-time-work/{organization}', 'workingHours')->whereNumber('organization')->middleware($deprecated('organizations/{organization}/working-hours'));
    Route::post('/register-org', 'signUp')->middleware($deprecated('organizations/sign-up'));
    Route::post('/validate-org-email', 'checkEmail')->middleware($deprecated('organizations/email-check'));
    Route::get('/organizations-locations', 'locations')->middleware($deprecated('organizations/locations'));
    Route::get('/all-org-without-times', 'withoutWorkingHours')->middleware($deprecated('organizations/without-working-hours'));
});

Route::get('/organizations-points', [OrganizationPrivacyPolicyController::class, 'index'])->middleware($deprecated('organization-policies'));
Route::get('/organiztions-terms', [OrganizationTermsConditionController::class, 'index'])->middleware($deprecated('organization-terms'));
Route::get('/org-reviews/{organization}', [OrganizationReviewController::class, 'forOrganization'])->whereNumber('organization')->middleware($deprecated('organizations/{organization}/reviews'));
Route::get('/org-reviews-numbers/{organization}', [OrganizationReviewController::class, 'summary'])->whereNumber('organization')->middleware($deprecated('organizations/{organization}/reviews/summary'));
Route::get('/active-offers', [OfferController::class, 'publicIndex'])->middleware($deprecated('offers'));
Route::get('/active-offers/{organization}', [OfferController::class, 'forOrganization'])->whereNumber('organization')->middleware($deprecated('organizations/{organization}/offers'));
Route::get('/all-times/{organization}', [AppointmentController::class, 'calendar'])->whereNumber('organization')->middleware($deprecated('organizations/{organization}/booked-times'));
Route::get('/review-like-user/{organization}/{userId}', [ReviewLikesCheckController::class, 'likedByUser'])->whereNumber(['organization', 'userId'])->middleware($deprecated('organizations/{organization}/review-likes/{userId}'));

Route::middleware('auth:sanctum')->group(function () use ($deprecated) {
    Route::controller(AppointmentController::class)->group(function () use ($deprecated) {
        Route::post('/pending-appointments/{organization}', 'blockTimes')->whereNumber('organization')->middleware($deprecated('organizations/{organization}/blocked-times'));
        Route::get('/appointments/{type}/{id}', 'index')->whereIn('type', ['user', 'organization'])->whereNumber('id')->middleware($deprecated('accounts/{type}/{id}/appointments'));
        Route::post('/cancel-appointment', 'cancelLegacy')->middleware($deprecated('appointments/{appointment}/cancel'));
        Route::delete('/delete-appointment', 'destroyLegacy')->middleware($deprecated('appointments/{appointment}'));
    });

    Route::post('/react-review', [ReviewLikesCheckController::class, 'storeLegacy'])->middleware($deprecated('organization-reviews/{review}/likes'));
    Route::delete('/review-like/{reviewId}/{userId}', [ReviewLikesCheckController::class, 'destroyLegacy'])->whereNumber(['reviewId', 'userId'])->middleware($deprecated('organization-reviews/{review}/likes'));

    Route::controller(OrganizationController::class)->group(function () use ($deprecated) {
        Route::post('/update-organization/{organization}', 'update')->whereNumber('organization')->middleware($deprecated('organizations/{organization}'));
        Route::post('/ckeck-organization-password/{organization}', 'checkPassword')->whereNumber('organization')->middleware($deprecated('organizations/{organization}/password-check'));
        Route::delete('/delete-organization/{organization}', 'destroy')->whereNumber('organization')->middleware($deprecated('organizations/{organization}'));
    });

    Route::post('/add-review', [OrganizationReviewController::class, 'store'])->middleware($deprecated('organization-reviews'));
    Route::delete('/delete-review/{review}', [OrganizationReviewController::class, 'destroy'])->whereNumber('review')->middleware($deprecated('organization-reviews/{review}'));

    Route::get('/account-offers', [OfferController::class, 'allForOrganizationLegacy'])->middleware($deprecated('organizations/{organization}/offers/all'));
    Route::post('/add-offer', [OfferController::class, 'store'])->middleware($deprecated('offers'));
    Route::get('/get-offer/{offer}', [OfferController::class, 'show'])->whereNumber('offer')->middleware($deprecated('offers/{offer}'));
});

Route::middleware(['auth:sanctum', 'checkAdmin'])->group(function () use ($deprecated) {
    Route::controller(OrganizationController::class)->group(function () use ($deprecated) {
        Route::post('/add-organization', 'store')->middleware($deprecated('dashboard/organizations'));
        Route::get('/dashboard/organizations-table', 'table')->middleware($deprecated('dashboard/organizations/table'));
        Route::get('/organizations-for-selection-table', 'table')->middleware($deprecated('dashboard/organizations/table'));
        Route::get('/dashboard/organizations-ids', 'ids')->middleware($deprecated('dashboard/organizations/ids'));
        Route::get('/dashboard/organizations-with-selected-data', 'options')->middleware($deprecated('dashboard/organizations/options'));
    });

    Route::controller(OfferController::class)->group(function () use ($deprecated) {
        Route::post('/dashboard/update-offer/{offer}', 'update')->whereNumber('offer')->middleware($deprecated('dashboard/offers/{offer}'));
        Route::post('/dashboard/update-status-offer/{offer}', 'updateStatus')->whereNumber('offer')->middleware($deprecated('dashboard/offers/{offer}/status'));
        Route::delete('/dashboard/delete-offer/{offer}', 'destroy')->whereNumber('offer')->middleware($deprecated('dashboard/offers/{offer}'));
    });

    // These three once wrote to the user terms table; they now manage the organization terms.
    Route::controller(OrganizationTermsConditionController::class)->group(function () use ($deprecated) {
        Route::post('/add-oranization-term', 'store')->middleware($deprecated('dashboard/organization-terms'));
        Route::post('/update-oranization-term/{term}', 'update')->whereNumber('term')->middleware($deprecated('dashboard/organization-terms/{term}'));
        Route::delete('/oranization-term/{term}', 'destroy')->whereNumber('term')->middleware($deprecated('dashboard/organization-terms/{term}'));
    });

    Route::controller(OrganizationPrivacyPolicyController::class)->group(function () use ($deprecated) {
        Route::post('/add-organization-point', 'store')->middleware($deprecated('dashboard/organization-policies'));
        Route::post('/update-organization-point/{policy}', 'update')->whereNumber('policy')->middleware($deprecated('dashboard/organization-policies/{policy}'));
        Route::delete('/organization-point/{policy}', 'destroy')->whereNumber('policy')->middleware($deprecated('dashboard/organization-policies/{policy}'));
    });
});
