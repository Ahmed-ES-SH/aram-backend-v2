<?php

namespace App\Models\Concerns;

use App\Support\Cache\VersionedCache;

/**
 * For every model that the public service pages show: any write drops their cache.
 *
 * Listens to updated as well as saved, because increment() fires only updated.
 */
trait FlushesServicePageCache
{
    public const SERVICE_PAGES_CACHE = 'service-pages';

    protected static function bootFlushesServicePageCache(): void
    {
        foreach (['saved', 'updated', 'deleted'] as $event) {
            static::$event(fn () => VersionedCache::flush(self::SERVICE_PAGES_CACHE));
        }
    }
}
