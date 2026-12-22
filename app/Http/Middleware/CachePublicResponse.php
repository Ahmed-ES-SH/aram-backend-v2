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
 * by session, because some lists show more to admins. A request with a parameter the routes
 * don't read, such as a free-text search, skips it too, so one-off keys can't fill it.
 * Only 200 answers are kept.
 */
class CachePublicResponse
{
    public const ALIAS = 'cache.public';

    /**
     * The query parameters the cached routes read. Any other parameter skips the cache, so
     * made-up parameters can't each add an entry. Free-text search parameters are not here.
     */
    private const CACHEABLE_PARAMETERS = [
        'page', 'id', 'limit', 'limit_number', 'main_page', 'video_id', 'parent_id', 'is_active', 'state', 'keyword_id',
    ];

    /** Longer values are not cached, for the same reason. */
    private const MAX_VALUE_LENGTH = 40;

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
        if (! $request->isMethod('GET') || $request->user('sanctum') !== null) {
            return false;
        }

        foreach ($request->query() as $name => $value) {
            if (! in_array($name, self::CACHEABLE_PARAMETERS, true)
                || ! is_scalar($value) || strlen((string) $value) > self::MAX_VALUE_LENGTH) {
                return false;
            }
        }

        return true;
    }
}
