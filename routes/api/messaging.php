<?php

use App\Http\Controllers\Messaging\ContactMessageController;
use App\Http\Controllers\Messaging\ConversationController;
use App\Http\Controllers\Messaging\MessageController;
use App\Http\Controllers\Messaging\NotificationController;
use App\Http\Controllers\Messaging\SMSController;
use App\Http\Middleware\DeprecatedRoute;
use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Support\Facades\Route;

// Messaging domain: chat conversations and messages, notifications, the contact form and SMS.

// Other internal services send SMS with the shared key in the x-api-key header.
Route::post('/internal/send-sms', [SMSController::class, 'send'])->middleware('check.api.key')->name('internal.sms.send');

Route::post('/contact-messages', [ContactMessageController::class, 'store'])->name('contact-messages.store');

Route::middleware('auth:sanctum')->group(function () {
    Route::controller(NotificationController::class)->group(function () {
        Route::post('/notifications', 'send')->name('notifications.send');
        Route::post('/notifications/read-all', 'markAllRead')->name('notifications.read-all');
        Route::get('/accounts/{type}/{id}/notifications', 'forAccount')
            ->whereIn('type', ['user', 'organization'])->whereNumber('id')->name('accounts.notifications.index');
        Route::get('/accounts/{type}/{id}/notifications/latest', 'latest')
            ->whereIn('type', ['user', 'organization'])->whereNumber('id')->name('accounts.notifications.latest');
    });

    Route::controller(ConversationController::class)->prefix('conversations')->name('conversations.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/active', 'setActive')->name('active.set');
        Route::delete('/active', 'clearActive')->name('active.clear');
        Route::get('/{conversation}', 'show')->whereNumber('conversation')->name('show');
        Route::post('/{conversation}/block', 'block')->whereNumber('conversation')->name('block');
        Route::delete('/{conversation}/block', 'unblock')->whereNumber('conversation')->name('unblock');
    });

    Route::controller(MessageController::class)->group(function () {
        Route::post('/messages', 'store')->name('messages.store');
        Route::delete('/messages/{message}', 'destroy')->whereNumber('message')->name('messages.destroy');
        Route::post('/conversations/{conversation}/read', 'markRead')->whereNumber('conversation')->name('conversations.read');
    });
});

Route::middleware(['auth:sanctum', 'checkAdmin'])->prefix('dashboard')->name('dashboard.')->group(function () {
    Route::post('/sms', [SMSController::class, 'send'])->name('sms.send');
    Route::post('/notifications/bulk', [NotificationController::class, 'sendBulk'])->name('notifications.bulk');

    Route::controller(ContactMessageController::class)->prefix('contact-messages')->name('contact-messages.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{contactMessage}', 'show')->whereNumber('contactMessage')->name('show');
        Route::put('/{contactMessage}', 'update')->whereNumber('contactMessage')->name('update');
        Route::delete('/{contactMessage}', 'destroy')->whereNumber('contactMessage')->name('destroy');
    });
});

// Deprecated aliases of the routes above, kept until the clients move. Removed in Phase 11.

$deprecated = fn (string $successor): string => DeprecatedRoute::ALIAS.':/api/'.$successor;

Route::post('/add-contact-message', [ContactMessageController::class, 'store'])->middleware($deprecated('contact-messages'));

Route::middleware('auth:sanctum')->group(function () use ($deprecated) {
    // Private-channel sign-in now lives at POST /api/broadcasting/auth (bootstrap/app.php).
    Route::post('/pusher/auth', [BroadcastController::class, 'authenticate'])->middleware($deprecated('broadcasting/auth'));

    Route::controller(NotificationController::class)->group(function () use ($deprecated) {
        Route::post('/send-notification', 'send')->middleware($deprecated('notifications'));
        Route::get('/notifications/{id}/{type}', 'forAccount')
            ->whereNumber('id')->whereIn('type', ['user', 'organization'])->middleware($deprecated('accounts/{type}/{id}/notifications'));
        Route::get('/last-ten-notifications/{id}/{type}', 'latest')
            ->whereNumber('id')->whereIn('type', ['user', 'organization'])->middleware($deprecated('accounts/{type}/{id}/notifications/latest'));
        Route::post('/make-notifications-readed/{id}', 'markAllRead')->whereNumber('id')->middleware($deprecated('notifications/read-all'));
    });

    Route::controller(ConversationController::class)->group(function () use ($deprecated) {
        Route::post('/start-conversation', 'store')->middleware($deprecated('conversations'));
        Route::get('/conversation/show', 'showLegacy')->middleware($deprecated('conversations/{conversation}'));
        Route::post('/active-conversation', 'setActive')->middleware($deprecated('conversations/active'));
        Route::post('/clear-active-conversation', 'clearActive')->middleware($deprecated('conversations/active'));
        Route::get('/user/{id}/conversations', 'index')->middleware($deprecated('conversations'));
        Route::delete('/conversations/{conversation}/unblock', 'unblock')->whereNumber('conversation')->middleware($deprecated('conversations/{conversation}/block'));
    });

    Route::controller(MessageController::class)->group(function () use ($deprecated) {
        Route::post('/send-message', 'store')->middleware($deprecated('messages'));
        Route::post('/conversation/mark-as-read', 'markReadLegacy')->middleware($deprecated('conversations/{conversation}/read'));
    });
});

Route::middleware(['auth:sanctum', 'checkAdmin'])->group(function () use ($deprecated) {
    Route::post('/send-sms', [SMSController::class, 'send'])->middleware($deprecated('dashboard/sms'));
    Route::post('/send-multiple-notification', [NotificationController::class, 'sendBulk'])->middleware($deprecated('dashboard/notifications/bulk'));

    Route::controller(ContactMessageController::class)->group(function () use ($deprecated) {
        Route::get('/contact-messages', 'index')->middleware($deprecated('dashboard/contact-messages'));
        Route::get('/contact-message/{contactMessage}', 'show')->middleware($deprecated('dashboard/contact-messages/{contactMessage}'));
        Route::post('/update-contact-message/{contactMessage}', 'update')->middleware($deprecated('dashboard/contact-messages/{contactMessage}'));
        Route::delete('/contact-message/{contactMessage}', 'destroy')->middleware($deprecated('dashboard/contact-messages/{contactMessage}'));
    });
});
