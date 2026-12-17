<?php

use App\Http\Controllers\Billing\CurrencyController;
use App\Http\Controllers\Billing\PaymentController;
use App\Http\Controllers\Billing\TransactionController;
use App\Http\Controllers\Billing\WalletController;
use App\Http\Controllers\Billing\WithdrawRequestController;
use Illuminate\Support\Facades\Route;

//  Currencies  Routes --------------------

Route::get('/currencies', [CurrencyController::class, 'index']);

Route::middleware(['auth:sanctum'])->group(function () {
    // Payment Routes ----

    Route::post('/payment/create-session', [PaymentController::class, 'createSession']);
    Route::post('/payment/webhook', [PaymentController::class, 'webhook']);
    Route::post('/payment/callback', [PaymentController::class, 'callback']);

    // WithdrawRequest Routes --

    Route::post('/wallet/withdraw', [WithdrawRequestController::class, 'withdraw']);

    //  wallet-user Routes -----

    Route::get('/wallet', [WalletController::class, 'show']);
    Route::get('/user-transactions', [TransactionController::class, 'getUserTransactions']);
});

Route::middleware(['auth:sanctum', 'checkAdmin'])->group(function () {
    //  Wallet balance Routes --------------

    Route::post('/wallet/deposit', [WalletController::class, 'deposit']);
    Route::post('/wallet/add-pending', [WalletController::class, 'addPending']);
    Route::post('/wallet/release-pending', [WalletController::class, 'releasePending']);

    // WithdrawRequest Routes --------------

    Route::post('/admin/withdraw-requests/{id}/approve', [WithdrawRequestController::class, 'approve']);
    Route::post('/admin/withdraw-requests/{id}/reject', [WithdrawRequestController::class, 'reject']);
    Route::get('/withdraw-requests', [WithdrawRequestController::class, 'index']);
    Route::get('/withdraw-requests/{id}', [WithdrawRequestController::class, 'show']);

    // Currencies  Routes --------------------

    Route::controller(CurrencyController::class)->group(function () {
        Route::post('/dashboard/add-currency', 'store');
        Route::get('/dashboard/currencies/{currencyId}', 'show');
        Route::post('/dashboard/update-currency/{currencyId}', 'update');
        Route::delete('/dashboard/currencies/{currencyId}', 'destroy');
    });
});
