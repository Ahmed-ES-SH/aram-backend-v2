<?php

namespace App\Models\Concerns;

use App\Support\Cache\VersionedCache;

/**
 * For every model that the public blog lists show: any write drops their cache.
 */
trait FlushesBlogCache
{
    public const BLOG_CACHE = 'blog';

    protected static function bootFlushesBlogCache(): void
    {
        VersionedCache::flushWhenWritten(static::class, self::BLOG_CACHE);
    }
}
