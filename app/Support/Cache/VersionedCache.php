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
        return Cache::remember("{$group}:".self::version($group).":{$key}", $seconds, $callback);
    }

    /**
     * Waits for the current transaction to commit, so a reader in between can't cache
     * the old rows under the new version.
     */
    public static function flush(string $group): void
    {
        DB::afterCommit(fn () => Cache::forever(self::versionKey($group), (string) Str::uuid()));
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
