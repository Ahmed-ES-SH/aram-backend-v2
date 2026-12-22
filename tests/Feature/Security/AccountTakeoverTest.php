<?php

use App\Models\Organization;
use App\Models\User;
use App\Services\Auth\GoogleAccountResolver;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

/**
 * Runs the Google callback for a Google account and returns the query string the
 * frontend receives (`code` or `error`).
 *
 * @return array<string, string>
 */
function googleCallbackFor(string $googleId, string $email, bool $emailVerified = true): array
{
    $googleUser = (new GoogleUser)
        ->setRaw(['email_verified' => $emailVerified])
        ->map(['id' => $googleId, 'name' => 'Google Person', 'email' => $email, 'avatar' => null]);
    Socialite::shouldReceive('driver->stateless->user')->andReturn($googleUser);

    $location = test()->get('/api/auth/google/callback')->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);

    return $query;
}

describe('AUTH-1: Google sign-in and existing accounts', function () {
    it('does not join an account whose email was never verified', function () {
        User::factory()->create(['email' => 'victim@example.com', 'password' => 'attacker-pass', 'email_verified_at' => null]);

        expect(googleCallbackFor('g-victim', 'victim@example.com'))
            ->toBe(['error' => GoogleAccountResolver::ERROR_ACCOUNT_EMAIL_UNVERIFIED]);
    });

    it('joins a verified account and signs out its other devices', function () {
        $user = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
        $user->createToken('old-laptop');

        $query = googleCallbackFor('g-owner', 'owner@example.com');

        expect($query)->toHaveKey('code')
            ->and($user->fresh())->social_id->toBe('g-owner')->social_type->toBe('google')
            ->and($user->tokens()->count())->toBe(0);
    });

    it('refuses an email that Google has not verified', function () {
        expect(googleCallbackFor('g-new', 'new@example.com', emailVerified: false))
            ->toBe(['error' => GoogleAccountResolver::ERROR_GOOGLE_EMAIL_UNVERIFIED])
            ->and(User::where('email', 'new@example.com')->exists())->toBeFalse();
    });

    it('refuses a second Google account for an account that is already linked', function () {
        User::factory()->create(['email' => 'linked@example.com', 'email_verified_at' => now(), 'social_id' => 'g-first', 'social_type' => 'google']);

        expect(googleCallbackFor('g-second', 'linked@example.com'))
            ->toBe(['error' => GoogleAccountResolver::ERROR_OTHER_GOOGLE_ACCOUNT]);
    });

    it('creates a new account as verified', function () {
        googleCallbackFor('g-fresh', 'fresh@example.com');

        expect(User::where('email', 'fresh@example.com')->sole()->email_verified_at)->not->toBeNull();
    });

    it('finds a linked account by its Google id even after the email changed', function () {
        $user = User::factory()->create(['email' => 'renamed@example.com', 'email_verified_at' => now(), 'social_id' => 'g-same', 'social_type' => 'google']);

        googleCallbackFor('g-same', 'old-address@example.com');

        expect(User::count())->toBe(1)->and($user->fresh()->email)->toBe('renamed@example.com');
    });
});
