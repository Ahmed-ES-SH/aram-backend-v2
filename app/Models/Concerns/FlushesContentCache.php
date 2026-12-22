<?php

namespace App\Models\Concerns;

use App\Support\Cache\VersionedCache;

/**
 * For every model that the public content pages and lists show: any write drops their cache.
 */
trait FlushesContentCache
{
    public const CONTENT_CACHE = 'content';

    protected static function bootFlushesContentCache(): void
    {
        VersionedCache::flushWhenWritten(static::class, self::CONTENT_CACHE);
    }
}
