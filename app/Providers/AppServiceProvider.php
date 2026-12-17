<?php

namespace App\Providers;

use App\Events\SubscriptionExpired;
use App\Listeners\SendSubscriptionExpiredNotification;
use App\Services\Billing\Contracts\PaymentGateway;
use App\Services\Billing\StripeGateway;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;
use Masbug\Flysystem\GoogleDriveAdapter;
use Pusher\Pusher;
use Stripe\StripeClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One Pusher client for chat and notifications; tests swap it for a fake.
        $this->app->singleton(Pusher::class, fn () => new Pusher(
            config('broadcasting.connections.pusher.key'),
            config('broadcasting.connections.pusher.secret'),
            config('broadcasting.connections.pusher.app_id'),
            [
                'cluster' => config('broadcasting.connections.pusher.options.cluster'),
                'useTLS' => config('broadcasting.connections.pusher.options.useTLS'),
            ]
        ));

        $this->app->singleton(StripeClient::class, fn () => new StripeClient([
            'api_key' => config('services.stripe.secret'),
        ]));
        $this->app->bind(PaymentGateway::class, StripeGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    // public function boot(): void
    // {
    //     ResetPassword::createUrlUsing(function (object $notifiable, string $token) {
    //         return config('app.frontend_url') . "/password-reset/$token?email={$notifiable->getEmailForPasswordReset()}";
    //     });

    //     Relation::morphMap([
    //         'user' => \App\Models\User::class,
    //         'organization' => \App\Models\Organization::class,
    //     ]);
    // }

    public function boot()
    {
        Relation::morphMap([
            'user' => \App\Models\User::class,
            'organization' => \App\Models\Organization::class,
        ]);

        Storage::extend('google', function ($app, $config) {
            $client = new \Google_Client;
            $client->setAuthConfig($config['service_account_json']);
            $client->setHttpClient(new \GuzzleHttp\Client(['verify' => false]));
            $service = new \Google_Service_Drive($client);
            $adapter = new GoogleDriveAdapter($service, $config['folderId']);

            return new Filesystem($adapter);
        });

        Event::listen(
            SubscriptionExpired::class,
            SendSubscriptionExpiredNotification::class
        );

        $this->configureRateLimiting();
    }

    /**
     * Sign-in and one-time-code routes are throttled per account and per IP,
     * so a 5-digit code can't be guessed by retrying.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('login:'.mb_strtolower((string) $request->input('login'))),
            Limit::perMinute(20)->by('login-ip:'.$request->ip()),
        ]);

        RateLimiter::for('one-time-codes', fn (Request $request) => [
            Limit::perMinute(5)->by('code:'.mb_strtolower((string) $request->input('email'))),
            Limit::perMinute(20)->by('code-ip:'.$request->ip()),
        ]);
    }
}
