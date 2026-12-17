<?php

namespace App\Providers;

use App\Http\Middleware\DeprecatedRoute;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

/**
 * Configures the generated API documentation (Scramble, served at /docs/api).
 */
class ApiDocsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Scramble always serves the docs in the local environment. Everywhere else the
        // docs routes use the session guard, which API token holders never sign in to,
        // so access is an explicit switch rather than a per-user check.
        Gate::define('viewApiDocs', fn ($user = null): bool => (bool) config('scramble.public'));

        Scramble::resolveTagsUsing(fn (RouteInfo $routeInfo): array => [self::tagFor($routeInfo->className())]);

        Scramble::configure()->withOperationTransformers(function (Operation $operation, RouteInfo $routeInfo): void {
            $successor = self::successorOf($routeInfo->route->gatherMiddleware());

            if ($successor !== null) {
                $operation->deprecated = true;
                $operation->description = trim("Deprecated: use `{$successor}` instead.\n\n{$operation->description}");
            }
        });
    }

    /**
     * The replacement URL of a route kept as a deprecated alias, read from its
     * `deprecated:{url}` middleware, or null for a current route.
     *
     * @param  array<int, mixed>  $middleware
     */
    public static function successorOf(array $middleware): ?string
    {
        foreach ($middleware as $entry) {
            if (is_string($entry) && str_starts_with($entry, DeprecatedRoute::ALIAS.':')) {
                return substr($entry, strlen(DeprecatedRoute::ALIAS) + 1);
            }
        }

        return null;
    }

    /**
     * Groups an endpoint as "{Domain} / {Controller}", so every domain's controllers sit
     * together in the docs sidebar. Example: App\Http\Controllers\Cards\CardCategoryController
     * becomes "Cards / Card Category".
     */
    public static function tagFor(?string $controllerClass): string
    {
        // Closure routes have no controller class.
        if ($controllerClass === null) {
            return 'Other';
        }

        $domain = class_basename(Str::beforeLast($controllerClass, '\\'));

        // Split "CardCategory" into "Card Category" but keep acronyms such as "SMS" whole.
        $controller = preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', Str::beforeLast(class_basename($controllerClass), 'Controller'));

        return "{$domain} / {$controller}";
    }
}
