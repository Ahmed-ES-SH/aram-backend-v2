<?php

namespace App\Models\Concerns;

/**
 * For every model that the public card lists show: any write drops their cache.
 */
trait FlushesCardCache
{
    use FlushesCacheGroup;

    public const CARDS_CACHE = 'cards';

    protected static function cacheGroup(): string
    {
        return self::CARDS_CACHE;
    }
}
