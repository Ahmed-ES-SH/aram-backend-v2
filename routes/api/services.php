<?php

use App\Http\Controllers\Services\ServiceCategoryController;
use App\Http\Controllers\Services\ServiceFormController;
use App\Http\Controllers\Services\ServiceFormFieldController;
use App\Http\Controllers\Services\ServiceFormSubmissionController;
use App\Http\Controllers\Services\ServiceOrderController;
use App\Http\Controllers\Services\ServicePageContactMessageController;
use App\Http\Controllers\Services\ServicePageController;
use App\Http\Controllers\Services\ServiceTrackingController;
use App\Http\Controllers\Services\TempUploadController;
use Illuminate\Support\Facades\Route;

// Service Pages API v1 Routes --

Route::controller(ServicePageController::class)->group(function () {
    // Public routes
    Route::get('/service-pages', 'index');
    Route::get('/service-pages/{id}', 'show');
});

//  Service page contact messages  ------

Route::post('/add-service-message', [ServicePageContactMessageController::class, 'store']);

//  Service Form Schema (Public) ----------

Route::get('/service/{slug}/form', [ServiceFormController::class, 'getFormSchema']);

//  Service Categories Routes ----------------

Route::get('/public-service-categories', [ServiceCategoryController::class, 'publicCategories']);
Route::get('/all-service-categories', [ServiceCategoryController::class, 'AllCategories']);
Route::get('/all-service-public-categories', [ServiceCategoryController::class, 'AllPublicCategories']);
Route::get('/service-categories', [ServiceCategoryController::class, 'index']);

Route::middleware(['auth:sanctum'])->group(function () {
    // service orders for user --

    Route::get('/user-service-orders', [ServiceOrderController::class, 'userServiceOrders']);
    Route::post('/store-service-order', [ServiceOrderController::class, 'StoreServiceOrder']);
    Route::get('/user-service-orders/{serviceOrder}', [ServiceOrderController::class, 'showOrder']);

    //  Service Tracking Routes (User) ----------

    Route::controller(ServiceTrackingController::class)->group(function () {
        Route::get('/my-service-trackings', 'myTrackings');
        Route::get('/my-service-trackings/{serviceTracking}', 'myTrackingShow');
        Route::get('/my-active-trackings-count', 'myActiveCount');
        Route::post('/cancel-my-tracking/{serviceTracking}', 'cancelMyTracking');
        Route::get('/tracking-by-order/{orderId}', 'getByOrder');
        Route::get('/tracking-by-invoice/{invoiceId}', 'getByInvoice');
    });

    //  Service Form Submission Routes (User) ---

    Route::controller(ServiceFormSubmissionController::class)->group(function () {
        Route::post('/submit-service-form/{serviceForm}', 'submit');
        Route::get('/my-form-submissions', 'mySubmissions');
        Route::get('/my-form-submission/{submission}', 'mySubmissionShow');
    });

    //  Temp File Upload Routes ------------------

    Route::controller(TempUploadController::class)->group(function () {
        Route::post('/uploads/temp', 'upload');
        Route::delete('/uploads/temp/{uuid}', 'destroy');
    });
});

Route::middleware(['auth:sanctum', 'checkAdmin'])->group(function () {
    //  service orders for admin --

    Route::get('/get-service-orders-options', [ServiceOrderController::class, 'getFilterOptions']);
    Route::get('/all-service-orders', [ServiceOrderController::class, 'index']);
    Route::post('/service-orders/create-invoice', [ServiceOrderController::class, 'createServiceOrderInvoice']);
    Route::get('/service-orders/{serviceOrder}', [ServiceOrderController::class, 'adminShow']);
    Route::post('/service-orders/{serviceOrder}/update-status', [ServiceOrderController::class, 'updateStatus']);

    //  Service Pages Routes ------------------
    Route::controller(ServicePageController::class)->group(function () {
        Route::get('/dashboard/service-pages', 'adminIndex');
        Route::get('/dashboard/service-pages/{id}', 'adminShow');
        Route::post('/dashboard/service-pages', 'store');
        Route::post('/dashboard/service-pages/{id}', 'update');
        Route::delete('/dashboard/service-pages/{id}', 'destroy');
    });

    //  service page contact messages Routes ---

    Route::controller(ServicePageContactMessageController::class)->group(function () {
        Route::post('/update-service-message/{message}', 'update');
        Route::delete('/delete-service-message/{message}', 'destroy');
    });

    // main Categories Routes ------------

    Route::controller(ServiceCategoryController::class)->group(function () {
        Route::post('/add-service-category', 'store');
        Route::post('/service-categories/search', 'search');
        Route::get('/service-category/{id}', 'show');
        Route::post('/update-service-category/{id}', 'update');
        Route::post('/update-service-category-state/{id}', 'updateState');
        Route::delete('/delete-service-category/{id}', 'destroy');
    });

    //  Service Tracking Routes (Admin) ---------

    Route::controller(ServiceTrackingController::class)->group(function () {
        // CRUD Routes
        Route::get('/service-trackings', 'index');
        Route::post('/add-service-tracking', 'store');
        Route::get('/service-tracking/{serviceTracking}', 'show');
        Route::post('/update-service-tracking/{serviceTracking}', 'update');
        Route::delete('/delete-service-tracking/{serviceTracking}', 'destroy');

        // Status and Phase Management
        Route::post('/service-tracking/{serviceTracking}/status', 'updateStatus');
        Route::post('/service-tracking/{serviceTracking}/phase', 'updatePhase');
        Route::post('/service-tracking/{serviceTracking}/advance-phase', 'advancePhase');

        // Statistics and Options
        Route::get('/service-tracking-statistics', 'statistics');
        Route::get('/service-tracking-options', 'getOptions');
    });

    //  Service Orders Routes (Admin) ------------

    Route::controller(ServiceOrderController::class)->group(function () {
        Route::get('/service-orders', 'index');
        Route::post('/add-service-order', 'store');
        Route::get('/service-order/{serviceOrder}', 'show');
        Route::post('/update-service-order/{serviceOrder}', 'update');
        Route::delete('/delete-service-order/{serviceOrder}', 'destroy');
    });

    //  Service Forms Routes (Admin) ------------

    Route::controller(ServiceFormController::class)->group(function () {
        Route::get('/service-forms', 'index');
        Route::post('/add-service-form', 'store');
        Route::get('/service-form/{serviceForm}', 'show');
        Route::post('/update-service-form/{serviceForm}', 'update');
        Route::delete('/delete-service-form/{serviceForm}', 'destroy');
        Route::post('/duplicate-service-form/{serviceForm}', 'duplicate');
        Route::post('/toggle-service-form/{serviceForm}', 'toggleActive');
    });

    //  Service Form Fields Routes (Admin) ------

    Route::controller(ServiceFormFieldController::class)->group(function () {
        Route::get('/service-form/{serviceForm}/fields', 'index');
        Route::post('/service-form/{serviceForm}/fields', 'store');
        Route::get('/service-form-field/{serviceFormField}', 'show');
        Route::post('/update-service-form-field/{serviceFormField}', 'update');
        Route::delete('/delete-service-form-field/{serviceFormField}', 'destroy');
        Route::post('/reorder-service-form-fields/{serviceForm}', 'reorder');
        Route::get('/service-form-field-types', 'getFieldTypes');
    });

    //  Service Form Submissions (Admin) --------

    Route::controller(ServiceFormSubmissionController::class)->group(function () {
        Route::get('/service-form-submissions', 'index');
        Route::get('/service-form-submission/{submission}', 'show');
        Route::post('/service-form-submission/{submission}/status', 'updateStatus');
        Route::delete('/delete-service-form-submission/{submission}', 'destroy');
        Route::get('/service-form-submission-statistics', 'statistics');
    });
});
