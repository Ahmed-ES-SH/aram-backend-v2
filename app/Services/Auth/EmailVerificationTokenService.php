<?php

namespace App\Services\Auth;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Tokens for the link in the verification email. Only a hash is stored, and a token works
 * for a limited time, so a token cannot be guessed from the time it was made or read from
 * a database copy.
 */
class EmailVerificationTokenService
{
    private const LIFETIME_HOURS = 48;

    /**
     * Stores a new token for the account, replacing any earlier one, and returns it for the link.
     */
    public function issue(User|Organization $account): string
    {
        $token = Str::random(64);

        $account->forceFill([
            'email_verification_token' => $this->hash($token),
            'email_verification_expires_at' => now()->addHours(self::LIFETIME_HOURS),
        ])->save();

        return $token;
    }

    public function matches(User|Organization $account, string $token): bool
    {
        return $token !== ''
            && $account->email_verification_token !== null
            && $account->email_verification_expires_at?->isFuture()
            && hash_equals($account->email_verification_token, $this->hash($token));
    }

    public function markVerified(User|Organization $account): void
    {
        $account->forceFill([
            'email_verified_at' => now(),
            'email_verification_token' => null,
            'email_verification_expires_at' => null,
        ]);

        if ($account instanceof Organization) {
            // Kept in step for clients that still read the flag.
            $account->email_verified = true;
        }

        $account->save();
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
