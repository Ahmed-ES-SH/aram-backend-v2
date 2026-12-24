<?php

use App\Mail\SendOTPCode;
use App\Models\Organization;
use App\Models\Promoter;
use App\Models\PromotionActivity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/*
 * The /api/auth/* endpoints, plus the old URLs that stay as deprecated aliases
 * until the final cleanup phase.
 */

it('signs a user in by email and returns the account with a token', function () {
    $user = User::factory()->create();

    $this->postJson('/api/auth/login', ['login' => $user->email, 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('type', 'user')
        ->assertJsonPath('account.id', $user->id)
        ->assertJsonPath('unread_count', 0)
        ->assertJsonPath('unread_notifications_count', 0)
        ->assertJsonPath('data', true)
        ->assertJsonMissingPath('account.password')
        ->assertJsonStructure(['message', 'token', 'notifications']);

    expect($user->fresh()->is_signed)->toBeTruthy();
});

it('signs an organization in with the same endpoint', function () {
    $organization = Organization::factory()->create();

    $this->postJson('/api/auth/login', ['login' => $organization->email, 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('type', 'organization')
        ->assertJsonPath('account.id', $organization->id);
});

it('refuses a wrong password with 401', function () {
    $user = User::factory()->create();

    $this->postJson('/api/auth/login', ['login' => $user->email, 'password' => 'wrong-password'])
        ->assertUnauthorized();
});

it('refuses a login that is neither an email nor a phone number', function () {
    $this->postJson('/api/auth/login', ['login' => 'not a login', 'password' => 'password'])
        ->assertUnprocessable();
});

it('returns the signed-in account', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('type', 'user')
        ->assertJsonPath('is_promoter', false);
});

it('recounts an active promoter\'s totals when the account is read', function () {
    $user = User::factory()->create();
    $promoter = Promoter::create([
        'promoter_id' => $user->id,
        'promoter_type' => 'user',
        'referral_code' => 'REF-TEST',
    ]);

    foreach ([['signup', null], ['signup', null], ['purchase', '12.50']] as [$activity, $commission]) {
        PromotionActivity::create([
            'promoter_id' => $user->id,
            'promoter_type' => 'user',
            'activity_type' => $activity,
            'commission_amount' => $commission,
            'is_active' => true,
        ]);
    }

    $this->actingAs($user, 'sanctum')->getJson('/api/auth/me')->assertJsonPath('is_promoter', true);

    $promoter->refresh();
    expect($promoter->total_signups)->toBe(2)
        ->and($promoter->total_purchases)->toBe(1)
        ->and((float) $promoter->total_earnings)->toBe(12.5);
});

it('signs out by revoking only the token in use', function () {
    $user = User::factory()->create();
    $token = $user->createToken('auth_token')->plainTextToken;
    $user->createToken('other-device');

    $this->withToken($token)->postJson('/api/auth/logout')->assertOk();

    expect($user->tokens()->pluck('name')->all())->toBe(['other-device']);
});

it('mails a 5-digit reset code and stores only its hash', function () {
    Mail::fake();
    $user = User::factory()->create();

    $this->postJson('/api/auth/password/reset-code', ['email' => $user->email])->assertOk();

    $stored = DB::table('password_reset_tokens')->where('email', $user->email)->value('token');
    Mail::assertQueued(SendOTPCode::class, fn (SendOTPCode $mail) => preg_match('/^\d{6}$/', $mail->otp) === 1
        && $stored !== $mail->otp
        && Hash::check($mail->otp, $stored));
});

it('accepts a fresh code at the verify endpoint', function () {
    $user = User::factory()->create();
    DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => Hash::make('123456'), 'created_at' => now()]);

    $this->postJson('/api/auth/password/reset-code/verify', ['email' => $user->email, 'otp' => '123456'])
        ->assertOk();
});

it('keeps answering on the old URL with a Deprecation header', function (string $method, string $old, string $new) {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->json($method, $old, ['login' => $user->email, 'password' => 'password', 'email' => $user->email])
        ->assertHeader('Deprecation', 'true')
        ->assertHeader('Link', "<{$new}>; rel=\"successor-version\"");
})->with([
    'login' => ['POST', '/api/login', '/api/auth/login'],
    'current user' => ['GET', '/api/current-user', '/api/auth/me'],
    'send code' => ['POST', '/api/send-otp', '/api/auth/password/reset-code'],
    'verify code' => ['POST', '/api/verify-otp', '/api/auth/password/reset-code/verify'],
    'reset password' => ['POST', '/api/reset-password', '/api/auth/password/reset'],
    'logout' => ['POST', '/api/logout', '/api/auth/logout'],
]);

it('sends no Deprecation header on the new URLs', function () {
    $this->actingAs(User::factory()->create(), 'sanctum')
        ->getJson('/api/auth/me')
        ->assertHeaderMissing('Deprecation');
});
