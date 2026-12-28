<?php

namespace App\Providers;

use App\Events\SubscriptionExpired;
use App\Listeners\SendSubscriptionExpiredNotification;
use App\Models\PersonalAccessToken;
use App\Services\Billing\Contracts\PaymentGateway;
use App\Services\Billing\StripeGateway;
use App\Support\Auth\AccountAccess;
use App\Support\Http\VisitorAddress;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use League\Flysystem\Filesystem;
use Masbug\Flysystem\GoogleDriveAdapter;
use Stripe\StripeClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(StripeClient::class, fn () => new StripeClient([
            'api_key' => config('services.stripe.secret'),
        ]));
        $this->app->bind(PaymentGateway::class, StripeGateway::class);

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
    }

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
     * so a reset code can't be guessed by retrying.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('login:'.mb_strtolower((string) $request->input('login'))),
            Limit::perMinute(20)->by('login-ip:'.$request->ip()),
        ]);

        // The one-time code has no account in the request to key on, so the limit is per IP.
        RateLimiter::for('google-exchange', fn (Request $request) => Limit::perMinute(10)->by('google-exchange-ip:'.$request->ip()));

        // Generous for a person at the dashboard; it caps what a stolen admin token can pull.
        RateLimiter::for('admin', fn (Request $request) => Limit::perMinute(300)->by('admin:'.AccountAccess::type($request->user()).':'.$request->user()?->getKey()));

        // New orders, checkouts and their uploads, per account: each one stores files and may open a Stripe session.
        RateLimiter::for('orders', fn (Request $request) => Limit::perMinute(10)->by('orders:'.AccountAccess::type($request->user()).':'.$request->user()?->getKey()));

        // Visits add to a promoter's totals, so one visitor and one referral code are both capped.
        RateLimiter::for('promoter-visits', fn (Request $request) => [
            Limit::perMinute(10)->by('visit-ip:'.VisitorAddress::of((string) $request->ip())),
            Limit::perDay(500)->by('visit-code:'.mb_strtolower((string) $request->input('ref_code'))),
        ]);

        // Each family request notifies its target, so one user can send only a few.
        RateLimiter::for('family-requests', fn (Request $request) => Limit::perHour(10)->by('family:'.AccountAccess::type($request->user()).':'.$request->user()?->getKey()));

        // Reviews move an organization's rating, so each account may post or change only a few an hour.
        RateLimiter::for('reviews', fn (Request $request) => Limit::perHour(10)->by('reviews:'.AccountAccess::type($request->user()).':'.$request->user()?->getKey()));

        // Notifications reach another account's inbox.
        RateLimiter::for('notifications', fn (Request $request) => Limit::perMinute(20)
            ->by('notifications:'.AccountAccess::type($request->user()).':'.$request->user()?->getKey()));

        // Public contact forms need no account, so they are capped per address.
        RateLimiter::for('contact-forms', fn (Request $request) => [
            Limit::perMinute(3)->by('contact-ip:'.$request->ip()),
            Limit::perDay(20)->by('contact-ip-day:'.$request->ip()),
        ]);

        // Each sign-up mails a confirmation link, so one address gets at most three a day.
        RateLimiter::for('newsletter', fn (Request $request) => [
            Limit::perMinute(5)->by('newsletter-ip:'.$request->ip()),
            Limit::perDay(3)->by('newsletter-email:'.mb_strtolower((string) $request->input('email'))),
        ]);

        // Checking a password with a stolen token must not become a way to guess it.
        RateLimiter::for('password-checks', fn (Request $request) => Limit::perMinute(5)
            ->by('password-check:'.AccountAccess::type($request->user()).':'.$request->user()?->getKey()));

        // Each sign-up creates an account and mails a link. An office or family may share one address.
        RateLimiter::for('sign-ups', fn (Request $request) => [
            Limit::perMinute(5)->by('sign-up-ip:'.$request->ip()),
            Limit::perDay(50)->by('sign-up-ip-day:'.$request->ip()),
        ]);

        RateLimiter::for('one-time-codes', fn (Request $request) => [
            Limit::perMinute(5)->by('code:'.mb_strtolower((string) $request->input('email'))),
            Limit::perMinute(20)->by('code-ip:'.$request->ip()),
        ]);

        // Password reset codes are also capped per day, so guessing cannot go on around the clock.
        RateLimiter::for('password-reset-daily', fn (Request $request) => Limit::perDay(20)
            ->by('reset-day:'.mb_strtolower((string) $request->input('email'))));
    }
}
