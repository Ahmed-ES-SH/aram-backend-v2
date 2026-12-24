<?php

use App\Http\Controllers\Users\EmailVerificationController;
use App\Http\Controllers\Users\FamilyMemberController;
use App\Http\Controllers\Users\TodoController;
use App\Http\Controllers\Users\UserController;
use App\Http\Middleware\DeprecatedRoute;
use Illuminate\Support\Facades\Route;

// Registration and email verification (public).

Route::post('/users', [UserController::class, 'store'])->middleware('throttle:sign-ups')->name('users.store');

Route::controller(EmailVerificationController::class)->prefix('email-verification')->name('email-verification.')->group(function () {
    Route::post('/', 'send')->middleware('throttle:one-time-codes')->name('send');
    // Opened from the link in the verification email.
    Route::get('/{id}', 'verify')->whereNumber('id')->name('verify');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::controller(UserController::class)->prefix('users')->name('users.')->group(function () {
        Route::get('/lookup', 'usersForCenter')->name('lookup');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        // Multipart uploads send POST with _method=PUT.
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::post('/{id}/password/check', 'checkPassword')->whereNumber('id')->middleware('throttle:password-checks')->name('password.check');
    });

    Route::controller(FamilyMemberController::class)->middleware('user.account')->prefix('family-members')->name('family-members.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/pending', 'pendingRequests')->name('pending');
        Route::post('/', 'store')->middleware('throttle:family-requests')->name('store');
        Route::post('/{id}/accept', 'accept')->whereNumber('id')->name('accept');
        Route::post('/{id}/reject', 'reject')->whereNumber('id')->name('reject');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });

    Route::controller(TodoController::class)->middleware('user.account')->prefix('todos')->name('todos.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });
});

Route::middleware(['auth:sanctum', 'checkAdmin', 'throttle:admin'])
    ->controller(UserController::class)
    ->prefix('dashboard/users')
    ->name('dashboard.users.')
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/options', 'usersWithSelectedData')->name('options');
        Route::get('/search', 'searchForUsers')->name('search');
        Route::get('/ids', 'getUsersIds')->name('ids');
        Route::get('/active-ids', 'getPublicUsersIds')->name('active-ids');
        Route::get('/count', 'getUsersCount')->name('count');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });

// Deprecated URLs. They answer exactly like the routes above, plus a Deprecation header that
// names the new URL. Remove in the final cleanup phase (docs/CLEANUP_PLAN.md).

$deprecated = fn (string $successor): string => DeprecatedRoute::ALIAS.':/api/'.$successor;

Route::post('/register', [UserController::class, 'store'])->middleware(['throttle:sign-ups', $deprecated('users')]);
Route::post('/send-verify-email', [EmailVerificationController::class, 'send'])
    ->middleware(['throttle:one-time-codes', $deprecated('email-verification')]);
// Verification emails sent before this change link here, so keep it until those links have expired.
Route::get('/verify-email/{id}', [EmailVerificationController::class, 'verify'])
    ->whereNumber('id')
    ->middleware($deprecated('email-verification/{id}'));

Route::middleware('auth:sanctum')->group(function () use ($deprecated) {
    Route::controller(FamilyMemberController::class)->middleware('user.account')->group(function () use ($deprecated) {
        Route::post('/add-family-member', 'store')->middleware(['throttle:family-requests', $deprecated('family-members')]);
        Route::post('/family/{id}/accept', 'accept')->whereNumber('id')->middleware($deprecated('family-members/{id}/accept'));
        Route::post('/family/{id}/reject', 'reject')->whereNumber('id')->middleware($deprecated('family-members/{id}/reject'));
        Route::delete('/family/{id}', 'destroy')->whereNumber('id')->middleware($deprecated('family-members/{id}'));
    });

    Route::controller(UserController::class)->group(function () use ($deprecated) {
        Route::get('/users-for-center', 'usersForCenter')->middleware($deprecated('users/lookup'));
        Route::get('/user/{id}', 'show')->whereNumber('id')->middleware($deprecated('users/{id}'));
        Route::post('/update-user/{id}', 'update')->whereNumber('id')->middleware($deprecated('users/{id}'));
    });
});

Route::middleware(['auth:sanctum', 'checkAdmin', 'throttle:admin'])->controller(UserController::class)->group(function () use ($deprecated) {
    Route::get('/users', 'index')->middleware($deprecated('dashboard/users'));
    Route::get('/users-with-selected-data', 'usersWithSelectedData')->middleware($deprecated('dashboard/users/options'));
    Route::get('/get-public-users-ids', 'getPublicUsersIds')->middleware($deprecated('dashboard/users/active-ids'));
    Route::get('/users-ids', 'getUsersIds')->middleware($deprecated('dashboard/users/ids'));
    Route::post('/search-for-user-by-name', 'searchForUsers')->middleware($deprecated('dashboard/users/search'));
    Route::delete('/delete-user/{id}', 'destroy')->whereNumber('id')->middleware($deprecated('dashboard/users/{id}'));
});
