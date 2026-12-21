<?php

namespace App\Services\Auth;

use App\Models\Organization;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Signs an account in on one device. Each device gets its own Sanctum token, so an account
 * can stay signed in on several devices and sign out of each one separately.
 */
class AccountSessionService
{
    /** The name every token had before devices were named, kept for clients that send none. */
    private const DEFAULT_DEVICE_NAME = 'auth_token';

    /** The length of personal_access_tokens.user_agent. */
    private const USER_AGENT_MAX_LENGTH = 512;

    /**
     * Issues a token for the device that sent $request and returns its plain-text value.
     */
    public function start(User|Organization $account, Request $request, ?string $deviceName): string
    {
        $issuedAt = now();
        $newToken = $account->createToken(
            $deviceName ?: self::DEFAULT_DEVICE_NAME,
            ['*'],
            PersonalAccessToken::expiryFrom($issuedAt, $issuedAt),
        );

        $newToken->accessToken->forceFill([
            'ip_address' => $request->ip(),
            'user_agent' => Str::substr((string) $request->userAgent(), 0, self::USER_AGENT_MAX_LENGTH),
        ])->save();

        $this->signOutLeastRecentDevices($account);
        $account->refreshSignedInFlag();

        return $newToken->plainTextToken;
    }

    /**
     * Keeps the `max_devices` most recently used sessions.
     */
    private function signOutLeastRecentDevices(User|Organization $account): void
    {
        $keptIds = $account->tokens()
            ->mostRecentlyUsedFirst()
            ->limit((int) config('auth.sessions.max_devices'))
            ->pluck('id');

        $account->tokens()->whereNotIn('id', $keptIds)->delete();
    }
}
