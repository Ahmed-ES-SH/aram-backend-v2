<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

function storeResetCode(User $user, string $code, int $minutesAgo): void
{
    DB::table('password_reset_tokens')->insert([
        'email' => $user->email,
        'token' => Hash::make($code),
        'created_at' => now()->subMinutes($minutesAgo),
    ]);
}

it('rejects an expired code when checking it', function () {
    $user = User::factory()->create();
    storeResetCode($user, '123456', minutesAgo: 6);

    $this->postJson('/api/verify-otp', ['email' => $user->email, 'otp' => '123456'])
        ->assertUnprocessable();
});

it('rejects an expired code when resetting the password', function () {
    $user = User::factory()->create();
    storeResetCode($user, '123456', minutesAgo: 6);

    $this->postJson('/api/reset-password', ['email' => $user->email, 'otp' => '123456', 'password' => 'new-password-1'])
        ->assertStatus(400);

    expect(Hash::check('new-password-1', $user->fresh()->password))->toBeFalse();
});

it('resets the password with a fresh code', function () {
    $user = User::factory()->create();
    storeResetCode($user, '123456', minutesAgo: 1);

    $this->postJson('/api/reset-password', ['email' => $user->email, 'otp' => '123456', 'password' => 'new-password-1'])
        ->assertOk();

    expect(Hash::check('new-password-1', $user->fresh()->password))->toBeTrue();
});

it('stops repeated guesses after five tries a minute', function (string $uri, array $body) {
    foreach (range(1, 5) as $try) {
        $this->postJson($uri, $body)->assertStatus(422);
    }

    $this->postJson($uri, $body)->assertTooManyRequests();
})->with([
    'code check' => ['/api/verify-otp', ['email' => 'nobody@example.com', 'otp' => '000000']],
    'login' => ['/api/login', ['login' => 'nobody@example.com']],
]);

it('answers an unknown email exactly like a known one and sends nothing (AUTH-5)', function () {
    Mail::fake();
    $known = $this->postJson('/api/auth/password/reset-code', ['email' => User::factory()->create()->email]);
    $unknown = $this->postJson('/api/auth/password/reset-code', ['email' => 'nobody@example.com']);

    expect($unknown->status())->toBe(200)->and($unknown->json())->toBe($known->json());
    Mail::assertQueuedCount(1);
    expect(DB::table('password_reset_tokens')->where('email', 'nobody@example.com')->exists())->toBeFalse();
});

it('still answers 422 for a malformed email', function () {
    $this->postJson('/api/auth/password/reset-code', ['email' => 'not-an-email'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('sends a 6-digit code', function () {
    Mail::fake();
    $user = User::factory()->create();

    $this->postJson('/api/auth/password/reset-code', ['email' => $user->email])->assertOk();

    Mail::assertQueued(App\Mail\SendOTPCode::class, fn ($mail) => strlen((string) $mail->otp) === 6);
});

it('kills a code after 5 wrong guesses, even if the right one comes next (AUTH-2)', function () {
    $user = User::factory()->create();
    storeResetCode($user, '123456', minutesAgo: 1);

    foreach (range(1, 5) as $guess) {
        $this->postJson('/api/auth/password/reset-code/verify', ['email' => $user->email, 'otp' => sprintf('%06d', $guess)])
            ->assertUnprocessable();
    }

    $this->travel(61)->seconds();
    $this->postJson('/api/auth/password/reset', ['email' => $user->email, 'otp' => '123456', 'password' => 'new-password-1'])
        ->assertStatus(400);
    expect(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeFalse();
});

it('caps reset code requests per email per day (AUTH-2)', function () {
    $user = User::factory()->create();

    // The per-minute limit allows 5, so step past it every 5 requests.
    foreach (range(1, 20) as $i) {
        $this->postJson('/api/auth/password/reset-code/verify', ['email' => $user->email, 'otp' => '000000'])->assertUnprocessable();
        if ($i % 5 === 0) {
            $this->travel(61)->seconds();
        }
    }

    $this->postJson('/api/auth/password/reset-code/verify', ['email' => $user->email, 'otp' => '000000'])->assertTooManyRequests();
});
