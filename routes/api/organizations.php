<?php

use App\Http\Controllers\Organizations\AppointmentController;
use App\Http\Controllers\Organizations\OfferController;
use App\Http\Controllers\Organizations\OrganizationController;
use App\Http\Controllers\Organizations\OrganizationPrivacyPolicyController;
use App\Http\Controllers\Organizations\OrganizationReviewController;
use App\Http\Controllers\Organizations\OrganizationTermsConditionController;
use App\Http\Controllers\Organizations\ReviewLikesCheckController;
use Illuminate\Support\Facades\Route;

//  Organizations Routes ------------------

Route::controller(OrganizationController::class)->group(function () {
    Route::get('/public-organizations', 'publishedOrganizations');
    Route::get('/categories-for-org/{organization}', 'categoriesForOrg');
    Route::get('/organizations-for-selection-table', 'OrganizationsForSelectionTable');
    Route::get('/top-public-organizations', 'TopTenPublicOrganizations');
    Route::get('/public-organizations-with-selected-data', 'publishedOrganizationswithSelectedData');
    Route::get('/get-public-organizations-ids', 'getPublicOrganizationsIds');
    Route::get('/active-organizations', 'activeOrganizations');
    Route::get('/organizations-count', 'organizationsCount');
    Route::get('/organizations/{id}', 'show');
    Route::get('/organization-time-work/{id}', 'getOrgTimeWork');
    Route::post('/register-org', 'storeOrganizationWithOffer');
    Route::post('/validate-org-email', 'validateEmail');
    Route::get('/organizations-locations', 'getLocations');
    Route::get('/all-org-without-times', 'getAllOrgsWithoutTimes');
});

//  organiztions  Routes ------------

Route::get('/organizations-points', [OrganizationPrivacyPolicyController::class, 'index']);

//  TermsCondition Routes ------

Route::get('/organiztions-terms', [OrganizationTermsConditionController::class, 'index']);

//  OrganizationReviews Routes ---

Route::controller(OrganizationReviewController::class)->group(function () {
    Route::get('/org-reviews/{id}', 'ReviewsForOrg');
    Route::get('/org-reviews-numbers/{id}', 'ReviewsNumbers');
});

Route::get('/active-offers', [OfferController::class, 'activeOffers']);
Route::get('/active-offers/{orgId}', [OfferController::class, 'activeOffersByOrganization']);

Route::controller(AppointmentController::class)->group(function () {
    Route::get('/organizations/{organization}/available-times', 'getAvailableTimes');
    Route::get('/all-times/{organization}', 'getAllAppointments');
    Route::get('/organizations/{organization}/all-times', 'getAllTimes');
});

// Check reviews Likes Routes ///////////

Route::get('/review-like-user/{orgId}/{userId}', [ReviewLikesCheckController::class, 'GetReviewsForUser']);

Route::middleware(['auth:sanctum'])->group(function () {
    //  Appointments Routes ------------------

    Route::controller(AppointmentController::class)->group(function () {
        Route::post('/organizations/{organization}/appointments', 'store');
        Route::post('/pending-appointments/{organization}', 'cancelAppointmentsByOwner');
        Route::post('/organizations/{organization}/appointments/{appointment}/response', 'respond');
        Route::get('/appointments/{type}/{id}', 'index');
        Route::post('/cancel-appointment', 'cancel');
        Route::delete('/delete-appointment', 'destroy');
    });

    // Check reviews Likes Routes ///////////

    Route::post('/react-review', [ReviewLikesCheckController::class, 'store']);
    Route::delete('/review-like/{reviewId}/{userId}', [ReviewLikesCheckController::class, 'destroy']);

    //  Organizations Routes ------------------

    Route::controller(OrganizationController::class)->group(function () {
        Route::post('/update-organization/{id}', 'update');
        Route::post('/ckeck-organization-password/{id}', 'checkOrgPassword');
        Route::delete('/delete-organization/{id}', 'destroy');
    });

    //  OrganizationReviews Routes ---
    Route::controller(OrganizationReviewController::class)->group(function () {
        Route::post('/add-review', 'store');
        Route::delete('/delete-review/{id}', 'destroy');
    });

    //  Coupons Routes ------------

    Route::get('/account-offers', [OfferController::class, 'accountOffers']);
    Route::post('/add-offer', [OfferController::class, 'store']);
    Route::get('/get-offer/{id}', [OfferController::class, 'show']);
});

Route::middleware(['auth:sanctum', 'checkAdmin'])->group(function () {
    //  Organizations Routes ------------------

    Route::controller(OrganizationController::class)->group(function () {
        Route::post('/add-organization', 'store');
        Route::get('/dashboard/organizations', 'index');
        Route::get('/dashboard/organizations-table', 'OrganizationsForSelectionTable');
        Route::get('/dashboard/organizations-ids', 'getOrganizationsIds');
        Route::get('/dashboard/organizations-with-selected-data', 'organizationWithSelectedData');
    });

    //  Offers Routes ------------

    Route::controller(OfferController::class)->group(function () {
        Route::get('/dashboard/offers', 'index');
        Route::post('/dashboard/update-offer/{id}', 'update');
        Route::post('/dashboard/update-status-offer/{id}', 'updateStatus');
        Route::delete('/dashboard/delete-offer/{id}', 'destroy');
    });

    // organizations privacy policy Routes -----------

    Route::controller(OrganizationPrivacyPolicyController::class)->group(function () {
        Route::post('/add-organization-point', 'store');
        Route::post('/update-organization-point/{id}', 'update');
        Route::delete('/organization-point/{id}', 'destroy');
    });
});
