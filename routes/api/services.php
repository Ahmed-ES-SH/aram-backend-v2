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
use App\Http\Middleware\DeprecatedRoute;
use Illuminate\Support\Facades\Route;

// Services domain: service pages and their categories, contact messages and forms, the orders
// placed for a service, their tracking, and the files uploaded before an order is placed.

$deprecated = fn (string $successor): string => DeprecatedRoute::ALIAS.':/api/'.$successor;

Route::get('/service-pages', [ServicePageController::class, 'index'])->name('service-pages.index');
Route::get('/service-pages/{id}', [ServicePageController::class, 'show'])->whereNumber('id')->name('service-pages.show');
Route::get('/service-pages/{slug}/form', [ServiceFormController::class, 'getFormSchema'])->name('service-pages.form');
Route::post('/service-messages', [ServicePageContactMessageController::class, 'store'])->middleware('throttle:contact-forms')->name('service-messages.store');

Route::controller(ServiceCategoryController::class)->prefix('service-categories')->name('service-categories.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/featured', 'publicCategories')->name('featured');
    Route::get('/all', 'AllCategories')->name('all');
});

// Deprecated public aliases, kept while the frontend moves to the URLs above.
Route::post('/add-service-message', [ServicePageContactMessageController::class, 'store'])->middleware(['throttle:contact-forms', $deprecated('service-messages')]);
Route::get('/service/{slug}/form', [ServiceFormController::class, 'getFormSchema'])->middleware($deprecated('service-pages/{slug}/form'));
Route::controller(ServiceCategoryController::class)->group(function () use ($deprecated) {
    Route::get('/public-service-categories', 'publicCategories')->middleware($deprecated('service-categories/featured'));
    Route::get('/all-service-categories', 'AllCategories')->middleware($deprecated('service-categories/all'));
    Route::get('/all-service-public-categories', 'AllCategories')->middleware($deprecated('service-categories/all'));
});

Route::middleware('auth:sanctum')->group(function () use ($deprecated) {
    Route::controller(ServiceOrderController::class)->prefix('service-orders')->name('service-orders.')->group(function () {
        Route::post('/', 'StoreServiceOrder')->middleware('throttle:orders')->name('store');
        Route::get('/mine', 'userServiceOrders')->name('mine');
        Route::get('/{serviceOrder}', 'show')->whereNumber('serviceOrder')->name('show');
    });

    Route::controller(ServiceTrackingController::class)->group(function () {
        Route::get('/service-trackings/mine', 'myTrackings')->name('service-trackings.mine');
        Route::get('/service-trackings/mine/active-count', 'myActiveCount')->name('service-trackings.mine.active-count');
        Route::get('/service-trackings/{serviceTracking}', 'show')->whereNumber('serviceTracking')->name('service-trackings.show');
        Route::post('/service-trackings/{serviceTracking}/cancel', 'cancelMyTracking')->whereNumber('serviceTracking')->name('service-trackings.cancel');
        Route::get('/service-orders/{orderId}/tracking', 'getByOrder')->whereNumber('orderId')->name('service-orders.tracking');
        Route::get('/invoices/{invoiceId}/tracking', 'getByInvoice')->whereNumber('invoiceId')->name('invoices.tracking');
    });

    Route::controller(ServiceFormSubmissionController::class)->group(function () {
        Route::post('/service-forms/{serviceForm}/submissions', 'submit')->name('service-forms.submissions.store');
        Route::get('/form-submissions/mine', 'mySubmissions')->name('form-submissions.mine');
        Route::get('/form-submissions/{submission}', 'show')->whereNumber('submission')->name('form-submissions.show');
    });

    Route::controller(TempUploadController::class)->prefix('uploads/temp')->name('uploads.temp.')->group(function () {
        Route::post('/', 'upload')->middleware('throttle:orders')->name('store');
        Route::delete('/{uuid}', 'destroy')->name('destroy');
    });

    // Deprecated aliases, kept while the frontend moves to the URLs above.
    Route::controller(ServiceOrderController::class)->group(function () use ($deprecated) {
        Route::post('/store-service-order', 'StoreServiceOrder')->middleware(['throttle:orders', $deprecated('service-orders')]);
        Route::get('/user-service-orders', 'userServiceOrders')->middleware($deprecated('service-orders/mine'));
        Route::get('/user-service-orders/{serviceOrder}', 'show')->middleware($deprecated('service-orders/{serviceOrder}'));
    });

    Route::controller(ServiceTrackingController::class)->group(function () use ($deprecated) {
        Route::get('/my-service-trackings', 'myTrackings')->middleware($deprecated('service-trackings/mine'));
        Route::get('/my-service-trackings/{serviceTracking}', 'show')->middleware($deprecated('service-trackings/{serviceTracking}'));
        Route::get('/my-active-trackings-count', 'myActiveCount')->middleware($deprecated('service-trackings/mine/active-count'));
        Route::post('/cancel-my-tracking/{serviceTracking}', 'cancelMyTracking')->middleware($deprecated('service-trackings/{serviceTracking}/cancel'));
        Route::get('/tracking-by-order/{orderId}', 'getByOrder')->middleware($deprecated('service-orders/{orderId}/tracking'));
        Route::get('/tracking-by-invoice/{invoiceId}', 'getByInvoice')->middleware($deprecated('invoices/{invoiceId}/tracking'));
    });

    Route::controller(ServiceFormSubmissionController::class)->group(function () use ($deprecated) {
        Route::post('/submit-service-form/{serviceForm}', 'submit')->middleware($deprecated('service-forms/{serviceForm}/submissions'));
        Route::get('/my-form-submissions', 'mySubmissions')->middleware($deprecated('form-submissions/mine'));
        Route::get('/my-form-submission/{submission}', 'show')->middleware($deprecated('form-submissions/{submission}'));
    });
});

Route::middleware(['auth:sanctum', 'checkAdmin', 'throttle:admin'])->prefix('dashboard')->name('dashboard.')->group(function () {
    Route::controller(ServiceOrderController::class)->prefix('service-orders')->name('service-orders.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/options', 'getFilterOptions')->name('options');
        Route::post('/invoices', 'createServiceOrderInvoice')->name('invoices.store');
        Route::get('/{serviceOrder}', 'show')->whereNumber('serviceOrder')->name('show');
        Route::put('/{serviceOrder}/status', 'updateStatus')->whereNumber('serviceOrder')->name('status');
    });

    Route::controller(ServicePageController::class)->prefix('service-pages')->name('service-pages.')->group(function () {
        Route::get('/', 'adminIndex')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'adminShow')->whereNumber('id')->name('show');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });

    Route::controller(ServicePageContactMessageController::class)->prefix('service-messages')->name('service-messages.')->group(function () {
        Route::put('/{message}', 'update')->whereNumber('message')->name('update');
        Route::delete('/{message}', 'destroy')->whereNumber('message')->name('destroy');
    });

    Route::controller(ServiceCategoryController::class)->prefix('service-categories')->name('service-categories.')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::get('/search', 'search')->name('search');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::put('/{id}/state', 'updateState')->whereNumber('id')->name('state');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });

    Route::controller(ServiceTrackingController::class)->prefix('service-trackings')->name('service-trackings.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/statistics', 'statistics')->name('statistics');
        Route::get('/options', 'getOptions')->name('options');
        Route::get('/{serviceTracking}', 'show')->whereNumber('serviceTracking')->name('show');
        Route::put('/{serviceTracking}', 'update')->whereNumber('serviceTracking')->name('update');
        Route::delete('/{serviceTracking}', 'destroy')->whereNumber('serviceTracking')->name('destroy');
        Route::put('/{serviceTracking}/status', 'updateStatus')->whereNumber('serviceTracking')->name('status');
        Route::put('/{serviceTracking}/phase', 'updatePhase')->whereNumber('serviceTracking')->name('phase');
        Route::post('/{serviceTracking}/advance-phase', 'advancePhase')->whereNumber('serviceTracking')->name('advance-phase');
    });

    Route::controller(ServiceFormController::class)->prefix('service-forms')->name('service-forms.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{serviceForm}', 'show')->whereNumber('serviceForm')->name('show');
        Route::put('/{serviceForm}', 'update')->whereNumber('serviceForm')->name('update');
        Route::delete('/{serviceForm}', 'destroy')->whereNumber('serviceForm')->name('destroy');
        Route::post('/{serviceForm}/duplicate', 'duplicate')->whereNumber('serviceForm')->name('duplicate');
        Route::post('/{serviceForm}/toggle-active', 'toggleActive')->whereNumber('serviceForm')->name('toggle-active');
    });

    Route::controller(ServiceFormFieldController::class)->name('service-form-fields.')->group(function () {
        Route::get('/service-forms/{serviceForm}/fields', 'index')->whereNumber('serviceForm')->name('index');
        Route::post('/service-forms/{serviceForm}/fields', 'store')->whereNumber('serviceForm')->name('store');
        Route::put('/service-forms/{serviceForm}/fields/order', 'reorder')->whereNumber('serviceForm')->name('reorder');
        Route::get('/service-form-fields/types', 'getFieldTypes')->name('types');
        Route::get('/service-form-fields/{serviceFormField}', 'show')->whereNumber('serviceFormField')->name('show');
        Route::put('/service-form-fields/{serviceFormField}', 'update')->whereNumber('serviceFormField')->name('update');
        Route::delete('/service-form-fields/{serviceFormField}', 'destroy')->whereNumber('serviceFormField')->name('destroy');
    });

    Route::controller(ServiceFormSubmissionController::class)->prefix('form-submissions')->name('form-submissions.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/statistics', 'statistics')->name('statistics');
        Route::get('/{submission}', 'show')->whereNumber('submission')->name('show');
        Route::put('/{submission}/status', 'updateStatus')->whereNumber('submission')->name('status');
        Route::delete('/{submission}', 'destroy')->whereNumber('submission')->name('destroy');
    });
});

// Deprecated admin aliases, kept while the frontend moves to the /dashboard URLs above.
Route::middleware(['auth:sanctum', 'checkAdmin', 'throttle:admin'])->group(function () use ($deprecated) {
    Route::controller(ServiceOrderController::class)->group(function () use ($deprecated) {
        Route::get('/get-service-orders-options', 'getFilterOptions')->middleware($deprecated('dashboard/service-orders/options'));
        Route::get('/all-service-orders', 'index')->middleware($deprecated('dashboard/service-orders'));
        Route::post('/service-orders/create-invoice', 'createServiceOrderInvoice')->middleware($deprecated('dashboard/service-orders/invoices'));
        Route::post('/service-orders/{serviceOrder}/update-status', 'updateStatus')->middleware($deprecated('dashboard/service-orders/{serviceOrder}/status'));
    });

    Route::post('/dashboard/service-pages/{id}', [ServicePageController::class, 'update'])->whereNumber('id')
        ->middleware($deprecated('dashboard/service-pages/{id}'));

    Route::controller(ServicePageContactMessageController::class)->group(function () use ($deprecated) {
        Route::post('/update-service-message/{message}', 'update')->middleware($deprecated('dashboard/service-messages/{message}'));
        Route::delete('/delete-service-message/{message}', 'destroy')->middleware($deprecated('dashboard/service-messages/{message}'));
    });

    Route::controller(ServiceCategoryController::class)->group(function () use ($deprecated) {
        Route::post('/add-service-category', 'store')->middleware($deprecated('dashboard/service-categories'));
        Route::post('/service-categories/search', 'search')->middleware($deprecated('dashboard/service-categories/search'));
        Route::get('/service-category/{id}', 'show')->middleware($deprecated('dashboard/service-categories/{id}'));
        Route::post('/update-service-category/{id}', 'update')->middleware($deprecated('dashboard/service-categories/{id}'));
        Route::post('/update-service-category-state/{id}', 'updateState')->middleware($deprecated('dashboard/service-categories/{id}/state'));
        Route::delete('/delete-service-category/{id}', 'destroy')->middleware($deprecated('dashboard/service-categories/{id}'));
    });

    Route::controller(ServiceTrackingController::class)->group(function () use ($deprecated) {
        Route::get('/service-trackings', 'index')->middleware($deprecated('dashboard/service-trackings'));
        Route::post('/add-service-tracking', 'store')->middleware($deprecated('dashboard/service-trackings'));
        Route::get('/service-tracking/{serviceTracking}', 'show')->middleware($deprecated('dashboard/service-trackings/{serviceTracking}'));
        Route::post('/update-service-tracking/{serviceTracking}', 'update')->middleware($deprecated('dashboard/service-trackings/{serviceTracking}'));
        Route::delete('/delete-service-tracking/{serviceTracking}', 'destroy')->middleware($deprecated('dashboard/service-trackings/{serviceTracking}'));
        Route::post('/service-tracking/{serviceTracking}/status', 'updateStatus')->middleware($deprecated('dashboard/service-trackings/{serviceTracking}/status'));
        Route::post('/service-tracking/{serviceTracking}/phase', 'updatePhase')->middleware($deprecated('dashboard/service-trackings/{serviceTracking}/phase'));
        Route::post('/service-tracking/{serviceTracking}/advance-phase', 'advancePhase')->middleware($deprecated('dashboard/service-trackings/{serviceTracking}/advance-phase'));
        Route::get('/service-tracking-statistics', 'statistics')->middleware($deprecated('dashboard/service-trackings/statistics'));
        Route::get('/service-tracking-options', 'getOptions')->middleware($deprecated('dashboard/service-trackings/options'));
    });

    Route::controller(ServiceFormController::class)->group(function () use ($deprecated) {
        Route::get('/service-forms', 'index')->middleware($deprecated('dashboard/service-forms'));
        Route::post('/add-service-form', 'store')->middleware($deprecated('dashboard/service-forms'));
        Route::get('/service-form/{serviceForm}', 'show')->middleware($deprecated('dashboard/service-forms/{serviceForm}'));
        Route::post('/update-service-form/{serviceForm}', 'update')->middleware($deprecated('dashboard/service-forms/{serviceForm}'));
        Route::delete('/delete-service-form/{serviceForm}', 'destroy')->middleware($deprecated('dashboard/service-forms/{serviceForm}'));
        Route::post('/duplicate-service-form/{serviceForm}', 'duplicate')->middleware($deprecated('dashboard/service-forms/{serviceForm}/duplicate'));
        Route::post('/toggle-service-form/{serviceForm}', 'toggleActive')->middleware($deprecated('dashboard/service-forms/{serviceForm}/toggle-active'));
    });

    Route::controller(ServiceFormFieldController::class)->group(function () use ($deprecated) {
        Route::get('/service-form/{serviceForm}/fields', 'index')->middleware($deprecated('dashboard/service-forms/{serviceForm}/fields'));
        Route::post('/service-form/{serviceForm}/fields', 'store')->middleware($deprecated('dashboard/service-forms/{serviceForm}/fields'));
        Route::get('/service-form-field/{serviceFormField}', 'show')->middleware($deprecated('dashboard/service-form-fields/{serviceFormField}'));
        Route::post('/update-service-form-field/{serviceFormField}', 'update')->middleware($deprecated('dashboard/service-form-fields/{serviceFormField}'));
        Route::delete('/delete-service-form-field/{serviceFormField}', 'destroy')->middleware($deprecated('dashboard/service-form-fields/{serviceFormField}'));
        Route::post('/reorder-service-form-fields/{serviceForm}', 'reorder')->middleware($deprecated('dashboard/service-forms/{serviceForm}/fields/order'));
        Route::get('/service-form-field-types', 'getFieldTypes')->middleware($deprecated('dashboard/service-form-fields/types'));
    });

    Route::controller(ServiceFormSubmissionController::class)->group(function () use ($deprecated) {
        Route::get('/service-form-submissions', 'index')->middleware($deprecated('dashboard/form-submissions'));
        Route::get('/service-form-submission/{submission}', 'show')->middleware($deprecated('dashboard/form-submissions/{submission}'));
        Route::post('/service-form-submission/{submission}/status', 'updateStatus')->middleware($deprecated('dashboard/form-submissions/{submission}/status'));
        Route::delete('/delete-service-form-submission/{submission}', 'destroy')->middleware($deprecated('dashboard/form-submissions/{submission}'));
        Route::get('/service-form-submission-statistics', 'statistics')->middleware($deprecated('dashboard/form-submissions/statistics'));
    });
});
