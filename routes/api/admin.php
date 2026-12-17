<?php

use App\Http\Controllers\Admin\DashboardMainPageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'checkAdmin'])->group(function () {
    //  Dashboard Main Page Routes ------------

    Route::get('/dashboard-main-page-stats', [DashboardMainPageController::class, 'getStats']);
    Route::get('/charts-data', [DashboardMainPageController::class, 'getChartsData']);
});
