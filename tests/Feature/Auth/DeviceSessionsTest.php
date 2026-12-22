<?php

use App\Models\Organization;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Services\Auth\GoogleSignInCodeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

/*
 * One account signed in on several devices (Phase 1 of docs/PERFORMANCE_SECURITY_PLAN.md).
 */

function signInOn(User|Organization $account, string $device): string
{
    app('auth')->forgetGuards();

    return test()->postJson('/api/auth/login', [
        'login' => $account->email, 'password' => 'password', 'device_name' => $device,
    ])->assertOk()->json('token');
}

function sessionsSeenWith(string $token): array
{
    app('auth')->forgetGuards();

    return test()->withToken($token)->getJson('/api/auth/sessions')->assertOk()->json('data');
}

function requestStatusWith(string $token): int
{
    app('auth')->forgetGuards();

    return test()->withToken($token)->getJson('/api/auth/me')->status();
}

it('lists each signed-in device and marks the current one', function () {
    $user = User::factory()->create();
    signInOn($user, 'Phone');
    $laptop = signInOn($user, 'Laptop');

    $sessions = collect(sessionsSeenWith($laptop));

    expect($sessions->pluck('device_name')->sort()->values()->all())->toBe(['Laptop', 'Phone'])
        ->and($sessions->firstWhere('is_current', true)['device_name'])->toBe('Laptop');
});

it('signs out one device and leaves the others signed in', function () {
    $user = User::factory()->create();
    $phone = signInOn($user, 'Phone');
    $laptop = signInOn($user, 'Laptop');
    $phoneId = (int) explode('|', $phone)[0];

    app('auth')->forgetGuards();
    $this->withToken($laptop)->deleteJson("/api/auth/sessions/{$phoneId}")->assertOk();

    expect(requestStatusWith($phone))->toBe(401)
        ->and(requestStatusWith($laptop))->toBe(200);
});

it('answers 404 for another account\'s device', function () {
    $owner = User::factory()->create();
    $ownerToken = signInOn($owner, 'Phone');
    $intruder = signInOn(User::factory()->create(), 'Laptop');
    $ownerTokenId = (int) explode('|', $ownerToken)[0];

    app('auth')->forgetGuards();
    $this->withToken($intruder)->deleteJson("/api/auth/sessions/{$ownerTokenId}")->assertNotFound();

    expect(requestStatusWith($ownerToken))->toBe(200);
});

it('signs out every other device and keeps the current one', function () {
    $organization = Organization::factory()->create();
    $phone = signInOn($organization, 'Phone');
    $tablet = signInOn($organization, 'Tablet');
    $laptop = signInOn($organization, 'Laptop');

    app('auth')->forgetGuards();
    $this->withToken($laptop)->deleteJson('/api/auth/sessions')->assertOk();

    expect([requestStatusWith($phone), requestStatusWith($tablet), requestStatusWith($laptop)])->toBe([401, 401, 200]);
});

it('signs out the least recently used device past the device limit', function () {
    config(['auth.sessions.max_devices' => 2]);
    $user = User::factory()->create();
    $first = signInOn($user, 'First');
    $this->travel(1)->minutes();
    $second = signInOn($user, 'Second');
    $this->travel(1)->minutes();
    requestStatusWith($first);
    $this->travel(1)->minutes();

    $third = signInOn($user, 'Third');

    expect([requestStatusWith($first), requestStatusWith($second), requestStatusWith($third)])->toBe([200, 401, 200]);
});

it('stops a token that has not been used for the idle period', function () {
    $token = signInOn(User::factory()->create(), 'Phone');

    $this->travel(31)->days();

    expect(requestStatusWith($token))->toBe(401);
});

it('stops a token at the maximum length even when it is used regularly', function () {
    $token = signInOn(User::factory()->create(), 'Phone');

    // Used every 29 days, the 30-day idle limit never ends it; the 90-day limit does.
    foreach ([29, 29, 29] as $days) {
        $this->travel($days)->days();
        expect(requestStatusWith($token))->toBe(200);
    }

    $this->travel(4)->days();
    expect(requestStatusWith($token))->toBe(401);
});

it('records a device\'s use at most once a minute', function () {
    $this->freezeTime();
    $user = User::factory()->create();
    $token = signInOn($user, 'Phone');
    $session = PersonalAccessToken::findToken($token);

    requestStatusWith($token);
    $firstUse = $session->fresh()->last_used_at;

    $this->travel(59)->seconds();
    requestStatusWith($token);
    expect($session->fresh()->last_used_at->equalTo($firstUse))->toBeTrue();

    $this->travel(1)->seconds();
    requestStatusWith($token);
    expect($session->fresh()->last_used_at->gt($firstUse))->toBeTrue()
        ->and($user->fresh()->last_seen_at)->not->toBeNull();
});

it('keeps is_signed until the last device signs out', function () {
    $user = User::factory()->create();
    $phone = signInOn($user, 'Phone');
    $laptop = signInOn($user, 'Laptop');

    app('auth')->forgetGuards();
    $this->withToken($phone)->postJson('/api/auth/logout')->assertOk();
    expect($user->fresh()->is_signed)->toBe(1);

    app('auth')->forgetGuards();
    $this->withToken($laptop)->postJson('/api/auth/logout')->assertOk();
    expect($user->fresh()->is_signed)->toBe(0);
});

it('refuses sign-in for a user who is not active', function (string $status) {
    $user = User::factory()->create(['status' => $status]);

    $this->postJson('/api/auth/login', ['login' => $user->email, 'password' => 'password'])->assertForbidden();

    expect($user->tokens()->count())->toBe(0);
})->with(['banned', 'inactive']);

it('signs a user out everywhere when an admin bans them', function () {
    $user = User::factory()->create();
    $token = signInOn($user, 'Phone');
    $admin = User::factory()->create(['role' => 'admin']);

    actingAsAccount($admin)->postJson("/api/users/{$user->id}", ['_method' => 'PUT', 'status' => 'banned'])->assertOk();

    expect(requestStatusWith($token))->toBe(401);
});

it('keeps the current device and signs out the others when the user changes their password', function () {
    $user = User::factory()->create();
    $phone = signInOn($user, 'Phone');
    $laptop = signInOn($user, 'Laptop');

    app('auth')->forgetGuards();
    $this->withToken($laptop)->postJson("/api/users/{$user->id}", ['_method' => 'PUT', 'password' => 'new-password-1', 'current_password' => 'password'])
        ->assertOk();

    expect([requestStatusWith($phone), requestStatusWith($laptop)])->toBe([401, 200]);
});

it('signs out every device when the password is reset with a code', function () {
    $user = User::factory()->create();
    $token = signInOn($user, 'Phone');
    DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => Hash::make('123456'), 'created_at' => now()]);

    app('auth')->forgetGuards();
    $this->postJson('/api/auth/password/reset', ['email' => $user->email, 'otp' => '123456', 'password' => 'new-password-1'])
        ->assertOk();

    expect(requestStatusWith($token))->toBe(401);
});

it('counts failed sign-ins and clears them on success', function () {
    $organization = Organization::factory()->create();

    $this->postJson('/api/auth/login', ['login' => $organization->email, 'password' => 'wrong-password'])->assertUnauthorized();
    expect($organization->fresh()->failed_attempts)->toBe(1);

    signInOn($organization, 'Laptop');
    expect($organization->fresh())
        ->failed_attempts->toBe(0)
        ->last_login_at->not->toBeNull();
});

it('redirects from Google with a one-time code instead of a token', function () {
    $googleUser = (new GoogleUser)->setRaw(['email_verified' => true])->map(['id' => 'g-1', 'name' => 'Mona', 'email' => 'mona@example.com', 'avatar' => null]);
    Socialite::shouldReceive('driver->stateless->user')->andReturn($googleUser);

    $location = $this->get('/api/auth/google/callback')->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect($query)->toHaveKey('code')->not->toHaveKey('token');

    $this->postJson('/api/auth/google/exchange', ['code' => $query['code'], 'device_name' => 'Phone'])
        ->assertOk()
        ->assertJsonPath('account.email', 'mona@example.com');
    $this->postJson('/api/auth/google/exchange', ['code' => $query['code']])->assertUnprocessable();
});

it('refuses the Google code for a banned user', function () {
    $user = User::factory()->create(['status' => 'banned']);
    $code = app(GoogleSignInCodeService::class)->issue($user);

    $this->postJson('/api/auth/google/exchange', ['code' => $code])->assertForbidden();
});
