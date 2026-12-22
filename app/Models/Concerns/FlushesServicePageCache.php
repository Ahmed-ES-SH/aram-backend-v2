<?php

namespace App\Models\Concerns;

/**
 * For every model that the public service pages show: any write drops their cache.
 */
trait FlushesServicePageCache
{
    use FlushesCacheGroup;

    public const SERVICE_PAGES_CACHE = 'service-pages';

    protected static function cacheGroup(): string
    {
        return self::SERVICE_PAGES_CACHE;
    }
}
