<?php

use App\Http\Controllers\Messaging\ContactMessageController;
use App\Http\Controllers\Messaging\ConversationController;
use App\Http\Controllers\Messaging\MessageController;
use App\Http\Controllers\Messaging\NotificationController;
use App\Http\Controllers\Messaging\PusherAuthController;
use App\Http\Controllers\Messaging\SMSController;
use Illuminate\Support\Facades\Route;

//  send sms   Routes ---------------------
Route::post('/internal/send-sms', [SMSController::class, 'send'])->middleware('check.api.key');

// Contact  Messages Routes --------

Route::post('/add-contact-message', [ContactMessageController::class, 'store']);

Route::middleware(['auth:sanctum'])->group(function () {
    // Pusher's client library signs private-channel subscriptions here.
    Route::post('/pusher/auth', PusherAuthController::class)->name('pusher.auth');

    //  Notifications   Routes -----

    Route::controller(NotificationController::class)->group(function () {
        Route::post('/send-notification', 'sendNotification');
        Route::get('/notifications/{id}/{type}', 'getNotificationsForAccount');
        Route::get('/last-ten-notifications/{id}/{type}', 'getLastTenNotifications');
        Route::post('/make-notifications-readed/{id}', 'makeAllNotificationsAsRead');
    });

    //  Conversations  Routes -------------------

    Route::controller(ConversationController::class)->group(function () {
        Route::post('/start-conversation', 'StoreConversation');
        Route::get('/conversation/show', 'getConversation');
        Route::post('/active-conversation', 'setActiveConversation');
        Route::post('/clear-active-conversation', 'clearActiveConversation');
        Route::get('/user/{id}/conversations', 'getUserConversations');
        Route::post('/conversations/{conversationId}/block', 'blockUser');
        Route::delete('/conversations/{conversationId}/unblock', 'unblockUser');
    });

    //  Messages  Routes ------------------------

    Route::controller(MessageController::class)->group(function () {
        Route::post('/send-message', 'store');
        Route::delete('/messages/{messageId}', 'destroy');
        Route::post('/conversation/mark-as-read', 'markAsRead');
    });
});

Route::middleware(['auth:sanctum', 'checkAdmin'])->group(function () {
    Route::post('/send-sms', [SMSController::class, 'send']);

    Route::controller(NotificationController::class)->group(function () {
        Route::post('/send-multiple-notification', 'sendMultipleNotification');
    });

    // Contact  Messages Routes --------

    Route::controller(ContactMessageController::class)->group(function () {
        Route::get('/contact-messages', 'index');
        Route::get('/contact-message/{id}', 'show');
        Route::post('/update-contact-message/{id}', 'update');
        Route::delete('/contact-message/{id}', 'destroy');
    });
});
