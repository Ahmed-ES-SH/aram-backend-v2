<?php

namespace App\Services\Auth;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Socialite\AbstractUser as GoogleUser;

/**
 * Finds or creates the user a Google sign-in belongs to.
 *
 * An existing account is joined only when Google confirms the email and the account has
 * proved it owns that email too. Otherwise anyone could sign up with someone else's
 * address and set a password, then share the account once the real owner signs in with Google.
 */
class GoogleAccountResolver
{
    public const ERROR_GOOGLE_EMAIL_UNVERIFIED = 'google_email_unverified';

    public const ERROR_ACCOUNT_EMAIL_UNVERIFIED = 'account_email_unverified';

    public const ERROR_ORGANIZATION_EMAIL = 'organization_email';

    public const ERROR_OTHER_GOOGLE_ACCOUNT = 'linked_to_other_google_account';

    /**
     * @throws GoogleSignInRefused when the account cannot be signed in with this Google account
     */
    public function resolve(GoogleUser $googleUser): User
    {
        if (! $this->googleVerifiedEmail($googleUser)) {
            throw new GoogleSignInRefused(self::ERROR_GOOGLE_EMAIL_UNVERIFIED);
        }

        $linked = User::where('social_type', 'google')->where('social_id', $googleUser->getId())->first();
        if ($linked !== null) {
            return $linked;
        }

        $existing = AccountLoginService::accountByEmail((string) $googleUser->getEmail());

        // A new user with this email would sign in ahead of the organization and lock it out.
        if ($existing instanceof Organization) {
            throw new GoogleSignInRefused(self::ERROR_ORGANIZATION_EMAIL);
        }

        return $existing === null ? $this->create($googleUser) : $this->link($existing, $googleUser);
    }

    private function googleVerifiedEmail(GoogleUser $googleUser): bool
    {
        $raw = $googleUser->getRaw();

        // Google's v3 userinfo and ID tokens use email_verified; the older v2 endpoint used verified_email.
        return filter_var($raw['email_verified'] ?? $raw['verified_email'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    private function create(GoogleUser $googleUser): User
    {
        $user = User::create([
            'name' => $googleUser->getName(),
            'email' => $googleUser->getEmail(),
            // users.password is required. Nobody knows this one; the user can set
            // their own later with a reset code.
            'password' => Str::random(40),
            'social_id' => $googleUser->getId(),
            'social_type' => 'google',
            'image' => $googleUser->getAvatar(),
        ]);

        // Google has verified the address, so the account starts verified.
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function link(User $user, GoogleUser $googleUser): User
    {
        if ($user->social_type === 'google' && $user->social_id !== null) {
            throw new GoogleSignInRefused(self::ERROR_OTHER_GOOGLE_ACCOUNT);
        }

        if ($user->email_verified_at === null) {
            throw new GoogleSignInRefused(self::ERROR_ACCOUNT_EMAIL_UNVERIFIED);
        }

        $user->forceFill([
            'social_id' => $googleUser->getId(),
            'social_type' => 'google',
            'image' => $user->image ?: $googleUser->getAvatar(),
        ])->save();

        // Linking a new way in ends every session that was started before it.
        $user->signOutEverywhere();

        return $user;
    }
}
