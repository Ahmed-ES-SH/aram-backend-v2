<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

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
    storeResetCode($user, '12345', minutesAgo: 6);

    $this->postJson('/api/verify-otp', ['email' => $user->email, 'otp' => '12345'])
        ->assertUnprocessable();
});

it('rejects an expired code when resetting the password', function () {
    $user = User::factory()->create();
    storeResetCode($user, '12345', minutesAgo: 6);

    $this->postJson('/api/reset-password', ['email' => $user->email, 'otp' => '12345', 'password' => 'new-password-1'])
        ->assertStatus(400);

    expect(Hash::check('new-password-1', $user->fresh()->password))->toBeFalse();
});

it('resets the password with a fresh code', function () {
    $user = User::factory()->create();
    storeResetCode($user, '12345', minutesAgo: 1);

    $this->postJson('/api/reset-password', ['email' => $user->email, 'otp' => '12345', 'password' => 'new-password-1'])
        ->assertOk();

    expect(Hash::check('new-password-1', $user->fresh()->password))->toBeTrue();
});

it('stops repeated guesses after five tries a minute', function (string $uri, array $body) {
    foreach (range(1, 5) as $try) {
        $this->postJson($uri, $body)->assertStatus(422);
    }

    $this->postJson($uri, $body)->assertTooManyRequests();
})->with([
    'code check' => ['/api/verify-otp', ['email' => 'nobody@example.com', 'otp' => '00000']],
    'login' => ['/api/login', ['login' => 'nobody@example.com']],
]);

// Regression: the send-code endpoint caught its own ValidationException and
// answered 500 with the validation message instead of 422.
it('answers 422 when asked to send a code for an unknown email', function () {
    $this->postJson('/api/send-otp', ['email' => 'nobody@example.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});
