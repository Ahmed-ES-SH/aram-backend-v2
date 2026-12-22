<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('subscriptions:check-expired')->hourly();

// Deletes sign-in tokens that expired more than a day ago (config/auth.php, sessions).
Schedule::command('sanctum:prune-expired --hours=24')->daily();

Schedule::command('app:expire-cards-command')
    ->hourly()
    ->withoutOverlapping()
    ->onFailure(function () {
        logger()->error('Expire cards command failed');
    });

// Deletes service order uploads that expired a week ago and were never attached to an order.
Schedule::command('uploads:prune-pending')->daily();
