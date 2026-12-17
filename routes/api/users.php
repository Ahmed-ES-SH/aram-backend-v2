<?php

use App\Http\Controllers\Users\FamilyMemberController;
use App\Http\Controllers\Users\TodoController;
use App\Http\Controllers\Users\UserController;
use Illuminate\Support\Facades\Route;

//  verify email Routes ----------------

Route::post('/send-verify-email', [UserController::class, 'sendVerifyEmail'])->middleware('throttle:one-time-codes');
Route::get('/verify-email/{id}', [UserController::class, 'verifyEmail']);
Route::post('/register', [UserController::class, 'store']);

Route::middleware(['auth:sanctum'])->group(function () {
    // family members Routes ---

    Route::controller(FamilyMemberController::class)->group(function () {
        Route::get('/family-members', 'index');
        Route::get('/family-members/pending', 'pendingRequests');
        Route::post('/add-family-member', 'store');
        Route::post('/family/{id}/accept', 'accept');
        Route::post('/family/{id}/reject', 'reject');
        Route::delete('/family/{id}', 'destroy');
    });

    //  Auth  users Routes -----

    Route::controller(UserController::class)->group(function () {
        Route::get('/users-for-center', 'usersForCenter');
        Route::get('/user/{id}', 'show');
        Route::post('/update-user/{id}', 'update');
        Route::post('/check-password-user/{id}', 'checkPassword');
    });

    //  To-Do List Routes -----------------------

    Route::controller(TodoController::class)->group(function () {
        Route::get('/todos', 'index');
        Route::post('/todos', 'store');
        Route::get('/todos/{id}', 'show');
        Route::put('/todos/{id}', 'update');
        Route::delete('/todos/{id}', 'destroy');
    });
});

Route::middleware(['auth:sanctum', 'checkAdmin'])->group(function () {
    // users Routes ------------

    Route::controller(UserController::class)->group(function () {
        Route::get('/users', 'index');
        Route::get('/users-with-selected-data', 'usersWithSelectedData');
        Route::get('/get-public-users-ids', 'getPublicUsersIds');
        Route::get('/users-ids', 'getUsersIds');
        Route::get('/users-count', 'getUsersCount');
        Route::post('/search-for-user-by-name', 'searchForUsers');
        Route::delete('/delete-user/{id}', 'destroy');
    });
});
