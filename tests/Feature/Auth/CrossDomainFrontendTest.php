<?php

use App\Models\User;

/*
 * The frontend lives on another domain and signs in with Bearer tokens only.
 */

beforeEach(function () {
    config([
        'cors.allowed_origins' => ['https://front.example.com'],
        // Even if the frontend's host is listed here, the API must stay stateless.
        'sanctum.stateful' => ['front.example.com'],
    ]);
});

function signInFromFrontend(): Illuminate\Testing\TestResponse
{
    User::factory()->create(['email' => 'reader@example.com', 'password' => 'long-enough-1', 'email_verified_at' => now()]);

    return test()->withHeaders(['Origin' => 'https://front.example.com', 'Referer' => 'https://front.example.com/login'])
        ->postJson('/api/auth/login', ['login' => 'reader@example.com', 'password' => 'long-enough-1']);
}

it('signs in from the frontend\'s domain without a session or CSRF cookie', function () {
    $response = signInFromFrontend()->assertOk();

    $cookies = array_map(fn ($cookie) => $cookie->getName(), $response->headers->getCookies());

    expect($cookies)->not->toContain('XSRF-TOKEN')
        ->and($cookies)->not->toContain(config('session.cookie'))
        ->and($response->json('token'))->toBeString();
});

it('accepts the Bearer token on a request from the frontend\'s domain', function () {
    $token = signInFromFrontend()->json('token');

    $this->withHeaders(['Origin' => 'https://front.example.com', 'Authorization' => "Bearer {$token}"])
        ->getJson('/api/auth/sessions')
        ->assertOk();
});

it('answers the browser\'s preflight for the frontend\'s domain only', function (string $origin, bool $allowed) {
    $response = $this->call('OPTIONS', '/api/auth/login', server: [
        'HTTP_ORIGIN' => $origin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type,accept-language',
    ]);

    // The browser refuses the answer unless this header names the page's own origin.
    expect($response->headers->get('Access-Control-Allow-Origin') === $origin)->toBe($allowed);
    if ($allowed) {
        expect(strtolower((string) $response->headers->get('Access-Control-Allow-Headers')))
            ->toContain('authorization')->toContain('accept-language');
    }
})->with([
    'the frontend' => ['https://front.example.com', true],
    'another site' => ['https://evil.example.net', false],
]);

it('sends a browser that opens a bad verification link back to the frontend, with the reason', function () {
    config(['app.frontend_url' => 'https://front.example.com']);
    $user = User::factory()->create(['email_verified_at' => null]);

    $this->get("/api/email-verification/{$user->id}?token=wrong&account_type=user")
        ->assertRedirect('https://front.example.com/login?verification=invalid');
    $this->get('/api/email-verification/999999?token=wrong&account_type=user')
        ->assertRedirect('https://front.example.com/login?verification=not_found');
});
