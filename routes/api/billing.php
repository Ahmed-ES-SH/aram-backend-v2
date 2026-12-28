<?php

use App\Http\Controllers\Billing\CheckoutController;
use App\Http\Controllers\Billing\CurrencyController;
use App\Http\Controllers\Billing\InvoiceController;
use App\Http\Controllers\Billing\StripeWebhookController;
use App\Http\Controllers\Billing\TransactionController;
use App\Http\Controllers\Billing\WalletController;
use App\Http\Controllers\Billing\WithdrawRequestController;
use App\Http\Middleware\DeprecatedRoute;
use Illuminate\Support\Facades\Route;

// Billing domain: Stripe checkout and its webhook, wallets and their transactions,
// withdraw requests, and the currency list.

$deprecated = fn (string $successor): string => DeprecatedRoute::ALIAS.':/api/'.$successor;

Route::get('/currencies', [CurrencyController::class, 'index'])->name('currencies.index');

// Stripe calls this without a token; the signature check in the controller is the guard.
Route::post('/stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');

Route::middleware('auth:sanctum')->group(function () use ($deprecated) {
    Route::post('/payment/create-session', [CheckoutController::class, 'store'])->middleware('throttle:orders')->name('payment.sessions.store');
    Route::get('/payment/invoices/{invoiceNumber}/status', [CheckoutController::class, 'status'])->name('payment.invoices.status');

    Route::get('/wallet', [WalletController::class, 'show'])->name('wallet.show');
    Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::post('/withdraw-requests', [WithdrawRequestController::class, 'store'])->name('withdraw-requests.store');

    // Deprecated aliases, kept while the frontend moves to the URLs above.
    Route::get('/user-transactions', [TransactionController::class, 'index'])->middleware($deprecated('transactions'));
    Route::post('/wallet/withdraw', [WithdrawRequestController::class, 'store'])->middleware($deprecated('withdraw-requests'));
});

Route::middleware(['auth:sanctum', 'checkAdmin', 'throttle:admin'])->prefix('dashboard')->name('dashboard.')->group(function () {
    Route::controller(WalletController::class)->prefix('wallets/{type}/{accountId}')->whereIn('type', ['user', 'organization'])
        ->whereNumber('accountId')->name('wallets.')->group(function () {
            Route::post('/deposit', 'deposit')->name('deposit');
            Route::post('/pending', 'addPending')->name('pending.store');
            Route::post('/pending/release', 'releasePending')->name('pending.release');
        });

    Route::controller(WithdrawRequestController::class)->prefix('withdraw-requests')->name('withdraw-requests.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{withdrawRequest}', 'show')->whereNumber('withdrawRequest')->name('show');
        Route::post('/{withdrawRequest}/approve', 'approve')->whereNumber('withdrawRequest')->name('approve');
        Route::post('/{withdrawRequest}/reject', 'reject')->whereNumber('withdrawRequest')->name('reject');
    });

    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');

    Route::controller(CurrencyController::class)->prefix('currencies')->name('currencies.')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::get('/{currency}', 'show')->whereNumber('currency')->name('show');
        Route::put('/{currency}', 'update')->whereNumber('currency')->name('update');
        Route::delete('/{currency}', 'destroy')->whereNumber('currency')->name('destroy');
    });
});

// Deprecated admin aliases, kept while the frontend moves to the /dashboard URLs above.
Route::middleware(['auth:sanctum', 'checkAdmin', 'throttle:admin'])->group(function () use ($deprecated) {
    Route::post('/wallet/deposit', [WalletController::class, 'depositLegacy'])
        ->middleware($deprecated('dashboard/wallets/{type}/{accountId}/deposit'));
    Route::post('/wallet/add-pending', [WalletController::class, 'addPendingLegacy'])
        ->middleware($deprecated('dashboard/wallets/{type}/{accountId}/pending'));
    Route::post('/wallet/release-pending', [WalletController::class, 'releasePendingLegacy'])
        ->middleware($deprecated('dashboard/wallets/{type}/{accountId}/pending/release'));

    Route::controller(WithdrawRequestController::class)->group(function () use ($deprecated) {
        Route::get('/withdraw-requests', 'index')->middleware($deprecated('dashboard/withdraw-requests'));
        Route::get('/withdraw-requests/{withdrawRequest}', 'show')->whereNumber('withdrawRequest')
            ->middleware($deprecated('dashboard/withdraw-requests/{withdrawRequest}'));
        Route::post('/admin/withdraw-requests/{withdrawRequest}/approve', 'approve')->whereNumber('withdrawRequest')
            ->middleware($deprecated('dashboard/withdraw-requests/{withdrawRequest}/approve'));
        Route::post('/admin/withdraw-requests/{withdrawRequest}/reject', 'reject')->whereNumber('withdrawRequest')
            ->middleware($deprecated('dashboard/withdraw-requests/{withdrawRequest}/reject'));
    });

    Route::controller(CurrencyController::class)->group(function () use ($deprecated) {
        Route::post('/dashboard/add-currency', 'store')->middleware($deprecated('dashboard/currencies'));
        Route::post('/dashboard/update-currency/{currency}', 'update')->whereNumber('currency')
            ->middleware($deprecated('dashboard/currencies/{currency}'));
    });
});
