<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * One-time codes that carry a finished Google sign-in from the redirect to the frontend.
 * The redirect URL holds only this short-lived code, never the account's token, because
 * a URL ends up in browser history and server logs.
 */
class GoogleSignInCodeService
{
    private const LIFETIME_SECONDS = 120;

    public function issue(User $user): string
    {
        $code = Str::random(64);

        Cache::put($this->cacheKey($code), $user->getKey(), self::LIFETIME_SECONDS);

        return $code;
    }

    /**
     * The user the code was issued for, or null when it is wrong, expired or already used.
     */
    public function redeem(string $code): ?User
    {
        $key = $this->cacheKey($code);

        // pull() reads and then deletes, so two requests at once could both read the code.
        // The lock lets one of them in; the other finds the code gone or the lock taken.
        $userId = Cache::lock("{$key}:redeem", self::LIFETIME_SECONDS)->get(fn () => Cache::pull($key));

        return is_int($userId) || is_string($userId) ? User::find($userId) : null;
    }

    private function cacheKey(string $code): string
    {
        return 'google-sign-in:'.hash('sha256', $code);
    }
}
