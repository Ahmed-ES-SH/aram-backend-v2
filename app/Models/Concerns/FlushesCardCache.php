<?php

namespace App\Models\Concerns;

use App\Support\Cache\VersionedCache;

/**
 * For every model that the public card lists show: any write drops their cache.
 */
trait FlushesCardCache
{
    public const CARDS_CACHE = 'cards';

    protected static function bootFlushesCardCache(): void
    {
        VersionedCache::flushWhenWritten(static::class, self::CARDS_CACHE);
    }
}
