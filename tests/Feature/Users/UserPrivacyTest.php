<?php

use App\Mail\VerifyEmail;
use App\Models\Organization;
use App\Models\User;
use App\Services\Auth\EmailVerificationTokenService;
use Illuminate\Support\Facades\Mail;

/*
 * Profile privacy, user-only routes and email verification (Phase 2 of
 * docs/PERFORMANCE_SECURITY_PLAN.md).
 */

it('shows another user only their public profile', function () {
    $other = User::factory()->create(['phone' => '0123456789']);

    actingAsAccount(User::factory()->create())->getJson("/api/users/{$other->id}")
        ->assertOk()
        ->assertExactJson([
            'data' => ['id' => $other->id, 'name' => $other->name, 'image' => $other->image],
            'message' => 'Data Founded Successfully',
        ]);
});

it('shows the full profile to the user themselves and to an admin', function (string $viewer) {
    $user = User::factory()->create(['phone' => '0123456789']);
    $account = $viewer === 'self' ? $user : User::factory()->create(['role' => 'admin']);

    actingAsAccount($account)->getJson("/api/users/{$user->id}")
        ->assertOk()
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonPath('data.phone', '0123456789')
        ->assertJsonMissingPath('data.email_verification_token');
})->with(['self', 'admin']);

it('refuses organization tokens on the family and todo routes', function (string $method, string $uri) {
    actingAsAccount(Organization::factory()->create())->json($method, $uri)->assertForbidden();
})->with([
    'family list' => ['GET', '/api/family-members'],
    'family add' => ['POST', '/api/family-members'],
    'family add, old URL' => ['POST', '/api/add-family-member'],
    'todo list' => ['GET', '/api/todos'],
    'todo add' => ['POST', '/api/todos'],
]);

it('mails a link whose token is stored only as a hash', function () {
    Mail::fake();
    $user = User::factory()->unverified()->create();

    $this->postJson('/api/email-verification', ['email' => $user->email])->assertOk();

    Mail::assertQueued(VerifyEmail::class, function (VerifyEmail $mail) use ($user) {
        parse_str((string) parse_url($mail->url, PHP_URL_QUERY), $query);

        return strlen($query['token']) === 64
            && $user->fresh()->email_verification_token === hash('sha256', $query['token']);
    });
});

it('refuses a verification link that is missing, wrong or expired', function (string $case) {
    $user = User::factory()->unverified()->create();
    $token = app(EmailVerificationTokenService::class)->issue($user);
    $sent = match ($case) {
        'missing' => '',
        'wrong' => str_repeat('x', 64),
        'expired' => $token,
    };

    if ($case === 'expired') {
        $this->travel(49)->hours();
    }

    $this->getJson("/api/email-verification/{$user->id}?token={$sent}&account_type=user")->assertStatus(400);

    expect($user->fresh()->email_verified_at)->toBeNull();
})->with(['missing', 'wrong', 'expired']);

// Regression: a user who never had a token (a Google sign-up) was verified by a link with none.
it('does not verify an account that has no token', function () {
    $user = User::factory()->unverified()->create(['email_verification_token' => null]);

    $this->getJson("/api/email-verification/{$user->id}?account_type=user")->assertStatus(400);
});

// Regression: organizations had no email_verified_at column, so verifying one answered 500.
it('verifies an organization\'s email', function () {
    $organization = Organization::factory()->create(['email_verified' => false]);
    $token = app(EmailVerificationTokenService::class)->issue($organization);

    $this->get("/api/email-verification/{$organization->id}?token={$token}&account_type=organization")->assertRedirect();

    expect($organization->fresh())
        ->email_verified_at->not->toBeNull()
        ->email_verified->toBeTruthy();
});
