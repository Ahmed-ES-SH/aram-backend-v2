<?php

namespace App\Models\Concerns;

use App\Support\Auth\AccountAccess;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * For accounts that sign in with Sanctum tokens: each token is one signed-in device.
 *
 * Changing the password signs out every other device, whichever route changed it, so a
 * stolen token stops working once the owner changes or resets the password.
 */
trait HasDeviceSessions
{
    public static function bootHasDeviceSessions(): void
    {
        static::updated(function (self $account) {
            if ($account->wasChanged('password')) {
                $account->signOutOtherDevices($account->tokenOfCaller());
            }
        });
    }

    public function signOutEverywhere(): void
    {
        $this->signOutOtherDevices(null);
    }

    /**
     * Deletes every token except $keepTokenId (null deletes them all).
     */
    public function signOutOtherDevices(?int $keepTokenId): void
    {
        $this->tokens()->when($keepTokenId, fn ($tokens) => $tokens->whereKeyNot($keepTokenId))->delete();
        $this->refreshSignedInFlag();
    }

    /**
     * `is_signed` says whether the account has at least one signed-in device.
     */
    public function refreshSignedInFlag(): void
    {
        $this->forceFill(['is_signed' => $this->tokens()->exists()])->saveQuietly();
    }

    /**
     * The token of the request when this account made it, so changing your own password
     * keeps the device you changed it on. An admin's change, or a reset, keeps none.
     */
    private function tokenOfCaller(): ?int
    {
        $caller = auth('sanctum')->user();

        if (! AccountAccess::owns($caller, (string) AccountAccess::type($this), $this->getKey())) {
            return null;
        }

        $token = $caller->currentAccessToken();

        return $token instanceof PersonalAccessToken ? $token->getKey() : null;
    }
}
