<?php

use App\Http\Controllers\Admin\DashboardMainPageController;
use App\Http\Middleware\DeprecatedRoute;
use Illuminate\Support\Facades\Route;

// Admin domain: the dashboard home page numbers and charts.

$deprecated = fn (string $successor): string => DeprecatedRoute::ALIAS.':/api/'.$successor;

Route::middleware(['auth:sanctum', 'checkAdmin', 'throttle:admin'])->group(function () use ($deprecated) {
    Route::controller(DashboardMainPageController::class)->prefix('dashboard')->name('dashboard.')->group(function () {
        Route::get('/stats', 'getStats')->name('stats');
        Route::get('/charts', 'getChartsData')->name('charts');
    });

    // Deprecated aliases, kept while the frontend moves to the URLs above.
    Route::get('/dashboard-main-page-stats', [DashboardMainPageController::class, 'getStats'])->middleware($deprecated('dashboard/stats'));
    Route::get('/charts-data', [DashboardMainPageController::class, 'getChartsData'])->middleware($deprecated('dashboard/charts'));
});
