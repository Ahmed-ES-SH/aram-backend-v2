<?php

use App\Models\Organization;
use App\Models\User;
use App\Services\Auth\GoogleAccountResolver;
use Illuminate\Support\Facades\Mail;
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

    it('refuses an email that belongs to an organization and creates no user (AUTH-101)', function () {
        Organization::factory()->create(['email' => 'clinic@example.com']);

        expect(googleCallbackFor('g-clinic', 'clinic@example.com'))->toBe(['error' => GoogleAccountResolver::ERROR_ORGANIZATION_EMAIL])
            ->and(User::count())->toBe(0);
    });

    it('finds a linked account by its Google id even after the email changed', function () {
        $user = User::factory()->create(['email' => 'renamed@example.com', 'email_verified_at' => now(), 'social_id' => 'g-same', 'social_type' => 'google']);

        googleCallbackFor('g-same', 'old-address@example.com');

        expect(User::count())->toBe(1)->and($user->fresh()->email)->toBe('renamed@example.com');
    });
});

describe('USERS-2 and ORG-2: changing the email or password', function () {
    beforeEach(fn () => Mail::fake());

    it('asks a user for the current password before changing the email', function () {
        $user = User::factory()->create(['email_verified_at' => now()]);

        actingAsAccount($user)->putJson("/api/users/{$user->id}", ['email' => 'new@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrorFor('current_password');
        actingAsAccount($user)->putJson("/api/users/{$user->id}", ['email' => 'new@example.com', 'current_password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrorFor('current_password');

        expect($user->fresh()->email)->not->toBe('new@example.com');
    });

    it('asks a user for the current password before changing the password', function () {
        $user = User::factory()->create();

        actingAsAccount($user)->putJson("/api/users/{$user->id}", ['password' => 'a-new-password'])
            ->assertUnprocessable()->assertJsonValidationErrorFor('current_password');
    });

    it('changes the email with the right password and asks to verify it again', function () {
        $user = User::factory()->create(['email' => 'old@example.com', 'email_verified_at' => now()]);

        actingAsAccount($user)->putJson("/api/users/{$user->id}", ['email' => 'new@example.com', 'current_password' => 'password'])
            ->assertOk();

        expect($user->fresh())->email->toBe('new@example.com')->email_verified_at->toBeNull();
        Mail::assertQueued(App\Mail\VerifyEmail::class, fn ($mail) => $mail->hasTo('new@example.com'));
        Mail::assertQueued(App\Mail\EmailChangedNotice::class, fn ($mail) => $mail->hasTo('old@example.com'));
    });

    it('does not ask an admin for the password of another account', function () {
        $user = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        actingAsAccount($admin)->putJson("/api/users/{$user->id}", ['email' => 'set-by-admin@example.com'])->assertOk();

        expect($user->fresh()->email)->toBe('set-by-admin@example.com');
    });

    it('leaves other profile changes without a password', function () {
        $user = User::factory()->create();

        actingAsAccount($user)->putJson("/api/users/{$user->id}", ['country' => 'Oman'])->assertOk();
    });

    it('asks an organization for its current password and resets verification', function () {
        $organization = Organization::factory()->create(['email' => 'org-old@example.com', 'email_verified_at' => now()]);

        actingAsAccount($organization)->putJson("/api/organizations/{$organization->id}", ['email' => 'org-new@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrorFor('current_password');

        actingAsAccount($organization)->putJson("/api/organizations/{$organization->id}", ['email' => 'org-new@example.com', 'current_password' => 'password'])
            ->assertOk();

        expect($organization->fresh())->email->toBe('org-new@example.com')->email_verified_at->toBeNull();
    });

    it('lets an organization send its unchanged email without a password', function () {
        $organization = Organization::factory()->create(['email' => 'same@example.com']);

        actingAsAccount($organization)->putJson("/api/organizations/{$organization->id}", ['email' => 'same@example.com', 'title' => 'New title'])
            ->assertOk();
    });

    it('refuses an organization email that a user already has', function () {
        User::factory()->create(['email' => 'taken@example.com']);
        $organization = Organization::factory()->create();

        actingAsAccount($organization)->putJson("/api/organizations/{$organization->id}", ['email' => 'taken@example.com', 'current_password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrorFor('email');
    });

    it('refuses passwords shorter than 8 characters', function () {
        $user = User::factory()->create();

        actingAsAccount($user)->putJson("/api/users/{$user->id}", ['password' => 'short', 'current_password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrorFor('password');
    });
});

describe('AUTH-3: login identifiers shared by a user and an organization', function () {
    it('refuses a user sign-up with an email an organization uses', function () {
        Organization::factory()->create(['email' => 'org@example.com']);

        $this->postJson('/api/users', userSignUp(['email' => 'org@example.com']))
            ->assertUnprocessable()->assertJsonValidationErrorFor('email');
    });

    it('refuses a user sign-up with a phone an organization uses', function () {
        Organization::factory()->create(['phone_number' => '0501234567']);

        $this->postJson('/api/users', userSignUp(['phone' => '0501234567']))
            ->assertUnprocessable()->assertJsonValidationErrorFor('phone');
    });

    it('refuses an organization phone that a user already has', function () {
        User::factory()->create(['phone' => '0507654321']);
        $organization = Organization::factory()->create();

        actingAsAccount($organization)->putJson("/api/organizations/{$organization->id}", ['phone_number' => '0507654321'])
            ->assertUnprocessable()->assertJsonValidationErrorFor('phone_number');
    });

    it('refuses a phone that another account of the same type already has', function () {
        User::factory()->create(['phone' => '0501112222']);
        [$first, $second] = Organization::factory()->count(2)->create();
        $first->update(['phone_number' => '0503334444']);

        $this->postJson('/api/users', userSignUp(['phone' => '0501112222']))
            ->assertUnprocessable()->assertJsonValidationErrorFor('phone');
        actingAsAccount($second)->putJson("/api/organizations/{$second->id}", ['phone_number' => '0503334444'])
            ->assertUnprocessable()->assertJsonValidationErrorFor('phone_number');
    });

    it('lets an account save its own phone again', function () {
        $user = User::factory()->create(['phone' => '0501112222']);
        $organization = Organization::factory()->create(['phone_number' => '0503334444']);

        actingAsAccount($user)->putJson("/api/users/{$user->id}", ['phone' => '0501112222'])->assertOk();
        actingAsAccount($organization)->putJson("/api/organizations/{$organization->id}", ['phone_number' => '0503334444'])->assertOk();
    });

    it('lets the organization sign in after the refused sign-up', function () {
        Organization::factory()->create(['email' => 'org@example.com']);
        $this->postJson('/api/users', userSignUp(['email' => 'org@example.com']))->assertUnprocessable();

        $this->postJson('/api/auth/login', ['login' => 'org@example.com', 'password' => 'password'])->assertOk();
    });
});

/**
 * @param  array<string, string>  $overrides
 * @return array<string, string>
 */
function userSignUp(array $overrides = []): array
{
    return [
        'name' => 'New Person',
        'email' => 'person@example.com',
        'password' => 'long-enough-1',
        'phone' => '0509999999',
        'gender' => 'male',
        'birth_date' => '1990-01-01',
        ...$overrides,
    ];
}
