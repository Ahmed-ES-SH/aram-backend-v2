<?php

namespace App\Http\Middleware;

use App\Support\Cache\VersionedCache;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Caches a public GET answer for guests, by URL and language, in one VersionedCache group.
 *
 * Use: `cache.public:{group},{seconds}`. Signed-in callers skip the cache, by token or
 * by session, because some lists show more to admins. Free-text searches skip it too, so one-off keys don't fill it.
 * Only 200 answers are kept.
 */
class CachePublicResponse
{
    public const ALIAS = 'cache.public';

    private const SEARCH_PARAMETERS = ['query', 'search', 'q'];

    public function handle(Request $request, Closure $next, string $group, string $seconds = '600'): Response
    {
        if (! $this->isCacheable($request)) {
            return $next($request);
        }

        $query = $request->query();
        ksort($query);
        $key = 'response:'.app()->getLocale().':'.$request->path().'?'.http_build_query($query);

        $body = VersionedCache::get($group, $key);
        if ($body !== null) {
            return JsonResponse::fromJsonString($body);
        }

        $response = $next($request);

        if ($response instanceof JsonResponse && $response->getStatusCode() === 200) {
            VersionedCache::put($group, $key, $response->getContent(), (int) $seconds);
        }

        return $response;
    }

    private function isCacheable(Request $request): bool
    {
        return $request->isMethod('GET')
            && ! $request->hasAny(self::SEARCH_PARAMETERS)
            && $request->user('sanctum') === null;
    }
}
