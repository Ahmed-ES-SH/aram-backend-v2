<?php

use App\Http\Middleware\CachePublicResponse;
use App\Http\Middleware\CheckAdmin;
use App\Http\Middleware\CheckApiKey;
use App\Http\Middleware\DeprecatedRoute;
use App\Http\Middleware\EnsureUserAccount;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Private-channel sign-in: POST /api/broadcasting/auth, with a Sanctum token from a user or an organization.
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum']],
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Sign-in is by Bearer token only, so the frontend can live on another domain. Sanctum's
        // cookie mode (EnsureFrontendRequestsAreStateful) is left out: it would start a session
        // and demand a CSRF cookie that a frontend on another domain cannot read.
        $middleware->api(prepend: [
            \App\Http\Middleware\SetLocale::class,
        ]);

        // There is no login page, so a guest is never redirected; the exception handler answers 401.
        $middleware->redirectGuestsTo(fn (Request $request) => null);

        $middleware->alias([
            'checkAdmin' => CheckAdmin::class,
            'check.api.key' => CheckApiKey::class,
            'user.account' => EnsureUserAccount::class,
            CachePublicResponse::ALIAS => CachePublicResponse::class,
            DeprecatedRoute::ALIAS => DeprecatedRoute::class,
        ]);

        // Check the admin role before route model binding, so non-admins get 403 for every id
        // instead of 404 for ids that do not exist.
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: CheckAdmin::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // The API has no login page to redirect to, so its errors are always JSON (a guest gets 401).
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
    })->create();
