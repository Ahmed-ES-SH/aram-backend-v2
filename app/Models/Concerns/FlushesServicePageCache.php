<?php

namespace App\Models\Concerns;

use App\Support\Cache\VersionedCache;

/**
 * For every model that the public service pages show: any write drops their cache.
 */
trait FlushesServicePageCache
{
    public const SERVICE_PAGES_CACHE = 'service-pages';

    protected static function bootFlushesServicePageCache(): void
    {
        VersionedCache::flushWhenWritten(static::class, self::SERVICE_PAGES_CACHE);
    }
}
