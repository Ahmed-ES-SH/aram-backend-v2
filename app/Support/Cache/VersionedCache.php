<?php

namespace App\Support\Cache;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Caches public read-mostly data by group, and drops a whole group at once.
 *
 * Each group has a version stored in the cache, and every key includes it, so a flush
 * only writes a new version: old entries are never read again and expire on their own.
 * This works on every cache store, including the database store that has no tags.
 */
final class VersionedCache
{
    public static function remember(string $group, string $key, int $seconds, Closure $callback): mixed
    {
        return Cache::remember(self::key($group, $key), $seconds, $callback);
    }

    public static function get(string $group, string $key): mixed
    {
        return Cache::get(self::key($group, $key));
    }

    public static function put(string $group, string $key, mixed $value, int $seconds): void
    {
        Cache::put(self::key($group, $key), $value, $seconds);
    }

    /**
     * Waits for the current transaction to commit, so a reader in between can't cache
     * the old rows under the new version.
     */
    public static function flush(string $group): void
    {
        DB::afterCommit(fn () => Cache::forever(self::versionKey($group), (string) Str::uuid()));
    }

    /**
     * Flushes the group whenever a model of the given class is written. Listens to updated as
     * well as saved, because increment() fires only updated.
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $modelClass
     */
    public static function flushWhenWritten(string $modelClass, string $group): void
    {
        foreach (['saved', 'updated', 'deleted'] as $event) {
            $modelClass::$event(fn () => self::flush($group));
        }
    }

    private static function key(string $group, string $key): string
    {
        return "{$group}:".self::version($group).":{$key}";
    }

    private static function version(string $group): string
    {
        return Cache::rememberForever(self::versionKey($group), fn () => (string) Str::uuid());
    }

    private static function versionKey(string $group): string
    {
        return "cache-version:{$group}";
    }
}
