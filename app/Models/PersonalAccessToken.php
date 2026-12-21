<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * A signed-in device. Sanctum writes `last_used_at` on every authenticated request;
 * this model writes it at most once a minute, and each write also moves the idle expiry
 * forward and records when the account was last seen.
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    private const USE_RECORDED_EVERY_SECONDS = 60;

    protected $fillable = [
        'name',
        'token',
        'abilities',
        'expires_at',
        'ip_address',
        'user_agent',
    ];

    /**
     * Most recently used first; a device never used counts from when it signed in.
     */
    public function scopeMostRecentlyUsedFirst(Builder $query): Builder
    {
        return $query->orderByRaw('COALESCE(last_used_at, created_at) DESC')->orderByDesc('id');
    }

    public function save(array $options = []): bool
    {
        if (! $this->isRecordingUse()) {
            return parent::save($options);
        }

        if ($this->useRecordedRecently()) {
            return true;
        }

        $this->expires_at = self::expiryFrom(now(), $this->created_at);
        $this->recordAccountSeen();

        return parent::save($options);
    }

    /**
     * When a token used at $usedAt stops working: after the idle period, but never later
     * than the maximum session length counted from when it was issued.
     */
    public static function expiryFrom(Carbon $usedAt, Carbon $issuedAt): Carbon
    {
        $idleExpiry = $usedAt->copy()->addDays((int) config('auth.sessions.idle_days'));
        $maxExpiry = $issuedAt->copy()->addDays((int) config('auth.sessions.max_days'));

        return $idleExpiry->min($maxExpiry);
    }

    /**
     * Sanctum's guard changes only `last_used_at` when it records a request.
     */
    private function isRecordingUse(): bool
    {
        return $this->exists && array_keys($this->getDirty()) === ['last_used_at'];
    }

    private function useRecordedRecently(): bool
    {
        $previous = $this->getOriginal('last_used_at');

        return $previous !== null
            && Carbon::parse($previous)->diffInSeconds(now()) < self::USE_RECORDED_EVERY_SECONDS;
    }

    /**
     * A query update, so the account's `updated_at` stays the time its data last changed.
     */
    private function recordAccountSeen(): void
    {
        $account = $this->tokenable;

        $account->newQuery()->toBase()->where($account->getKeyName(), $account->getKey())
            ->update(['last_seen_at' => now()]);
    }
}
