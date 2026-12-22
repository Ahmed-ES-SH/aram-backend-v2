<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Middleware\DeprecatedRoute;
use Illuminate\Support\Facades\Route;

// Auth routes. Login works for users and organizations; the reset-code flow is for users only.

Route::controller(AuthController::class)->prefix('auth')->name('auth.')->group(function () {
    Route::post('/login', 'login')->middleware('throttle:login')->name('login');

    Route::middleware(['throttle:one-time-codes', 'throttle:password-reset-daily'])->prefix('password')->name('password.')->group(function () {
        Route::post('/reset-code', 'sendOTP')->name('reset-code.send');
        Route::post('/reset-code/verify', 'verifyOTP')->name('reset-code.verify');
        Route::post('/reset', 'resetPassword')->name('reset');
    });

    Route::get('/google/redirect', 'redirectToGoogle')->name('google.redirect');
    Route::get('/google/callback', 'handleGoogleCallback')->name('google.callback');
    Route::post('/google/exchange', 'exchangeGoogleCode')->middleware('throttle:google-exchange')->name('google.exchange');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', 'getCurrentUser')->name('me');
        Route::post('/logout', 'logout')->name('logout');
    });
});

Route::controller(SessionController::class)->middleware('auth:sanctum')->prefix('auth/sessions')->name('auth.sessions.')
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::delete('/', 'destroyOthers')->name('destroy-others');
        Route::delete('/{session}', 'destroy')->whereNumber('session')->name('destroy');
    });

// Deprecated URLs. They answer exactly like the routes above, plus a Deprecation header that
// names the new URL. The rate limiters are keyed by input and IP, so both URLs share one limit.
// Remove in the final cleanup phase (docs/CLEANUP_PLAN.md).

$deprecated = fn (string $successor): string => DeprecatedRoute::ALIAS.':/api/auth/'.$successor;

Route::controller(AuthController::class)->group(function () use ($deprecated) {
    Route::post('/login', 'login')->middleware(['throttle:login', $deprecated('login')]);

    Route::middleware(['throttle:one-time-codes', 'throttle:password-reset-daily'])->group(function () use ($deprecated) {
        Route::post('/send-otp', 'sendOTP')->middleware($deprecated('password/reset-code'));
        Route::post('/verify-otp', 'verifyOTP')->middleware($deprecated('password/reset-code/verify'));
        Route::post('/reset-password', 'resetPassword')->middleware($deprecated('password/reset'));
    });

    Route::middleware('auth:sanctum')->group(function () use ($deprecated) {
        Route::get('/current-user', 'getCurrentUser')->middleware($deprecated('me'));
        Route::post('/logout', 'logout')->middleware($deprecated('logout'));
    });
});
