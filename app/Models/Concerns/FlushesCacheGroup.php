<?php

namespace App\Models\Concerns;

use App\Support\Cache\VersionedCache;

/**
 * Drops a VersionedCache group whenever the model is written.
 *
 * Listens to updated as well as saved, because increment() fires only updated.
 */
trait FlushesCacheGroup
{
    abstract protected static function cacheGroup(): string;

    protected static function bootFlushesCacheGroup(): void
    {
        foreach (['saved', 'updated', 'deleted'] as $event) {
            static::$event(fn () => VersionedCache::flush(static::cacheGroup()));
        }
    }
}
