<?php

namespace App\Models\Concerns;

/**
 * For every model that the public blog lists show: any write drops their cache.
 */
trait FlushesBlogCache
{
    use FlushesCacheGroup;

    public const BLOG_CACHE = 'blog';

    protected static function cacheGroup(): string
    {
        return self::BLOG_CACHE;
    }
}
