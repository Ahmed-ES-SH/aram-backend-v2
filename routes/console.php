<?php

use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    /** @var ClosureCommand $this */
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\Schedule;

Schedule::command('subscriptions:check-expired')->hourly();

Schedule::command('app:expire-cards-command')
    ->hourly()
    ->withoutOverlapping()
    ->onFailure(function () {
        logger()->error('Expire cards command failed');
    });
