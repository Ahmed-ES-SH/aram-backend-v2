<?php

use App\Mail\VerifyEmail;
use App\Models\FamilyMember;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Pusher\Pusher;

/*
 * The Users domain at its new URLs, plus the old URLs kept as deprecated aliases
 * until the final cleanup phase.
 */

function adminUser(): User
{
    return User::factory()->create(['role' => 'admin']);
}

it('registers a user with a hashed password', function () {
    $this->postJson('/api/users', [
        'name' => 'New Member',
        'email' => 'new.member@example.com',
        'password' => 'secret-pass-1',
        'phone' => '0123456789',
        'gender' => 'female',
        'birth_date' => '1995-04-01',
        'location' => '{"lat":30.04,"lng":31.24}',
    ])
        ->assertCreated()
        ->assertJsonPath('data.email', 'new.member@example.com')
        ->assertJsonPath('data.location.lat', 30.04)
        ->assertJsonMissingPath('data.password');

    expect(Hash::check('secret-pass-1', User::firstWhere('email', 'new.member@example.com')->password))->toBeTrue();
});

it('answers 404 for a user that does not exist', function () {
    actingAsAccount(User::factory()->create())->getJson('/api/users/999999')->assertNotFound();
});

it('lets a user update their own profile', function () {
    $user = User::factory()->create();

    actingAsAccount($user)->putJson("/api/users/{$user->id}", ['country' => 'EG'])
        ->assertOk()
        ->assertJsonPath('data.country', 'EG');
});

it('answers 401 when the password does not match', function () {
    $user = User::factory()->create();

    actingAsAccount($user)->postJson("/api/users/{$user->id}/password/check", ['password' => 'wrong-password'])
        ->assertUnauthorized();
});

it('keeps the user list and count for admins', function () {
    actingAsAccount(User::factory()->create())->getJson('/api/dashboard/users/count')->assertForbidden();

    // The non-admin above and the admin here.
    actingAsAccount(adminUser())->getJson('/api/dashboard/users/count')->assertOk()->assertJsonPath('data', 2);
});

it('searches users with a GET query at the new URL', function () {
    User::factory()->create(['name' => 'Mariam Hassan']);

    actingAsAccount(adminUser())->getJson('/api/dashboard/users/search?query=Mariam')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Mariam Hassan');
});

it('mails a verification link to the new URL and verifies with it', function () {
    Mail::fake();
    $user = User::factory()->unverified()->create();

    $this->postJson('/api/email-verification', ['email' => $user->email])->assertOk();

    $url = null;
    Mail::assertSent(VerifyEmail::class, function (VerifyEmail $mail) use (&$url) {
        $url = $mail->url;

        return true;
    });
    expect($url)->toContain("/api/email-verification/{$user->id}?");

    // Regression: the redirect read FRONTEND_URL with env(), which is empty once the config is cached.
    $this->get($url)->assertRedirect(config('app.frontend_url').'/login');
    expect($user->fresh()->email_verified_at)->not->toBeNull();
});

it('links both users when a family request is accepted', function () {
    $this->mock(Pusher::class)->shouldReceive('trigger');
    $sender = User::factory()->create();
    $recipient = User::factory()->create();

    $requestId = actingAsAccount($sender)
        ->postJson('/api/family-members', ['family_member_id' => $recipient->id, 'relationship' => 'brother'])
        ->assertCreated()
        ->json('data.id');

    actingAsAccount($sender)->postJson("/api/family-members/{$requestId}/accept")->assertNotFound();
    actingAsAccount($recipient)->postJson("/api/family-members/{$requestId}/accept")->assertOk();

    expect(FamilyMember::where('status', 'accepted')->count())->toBe(2);
});

it('keeps each todo private to its owner', function () {
    $owner = User::factory()->create();

    $todoId = actingAsAccount($owner)->postJson('/api/todos', ['title' => 'Call the clinic'])
        ->assertCreated()
        ->assertJsonPath('data.priority', 'medium')
        ->json('data.id');

    actingAsAccount(User::factory()->create())->getJson("/api/todos/{$todoId}")->assertNotFound();
    expect(Todo::count())->toBe(1);
});

it('keeps answering on the old URL with a Deprecation header', function (string $method, string $old, string $new) {
    actingAsAccount(adminUser())
        ->json($method, $old)
        ->assertHeader('Deprecation', 'true')
        ->assertHeader('Link', "<{$new}>; rel=\"successor-version\"");
})->with([
    'register' => ['POST', '/api/register', '/api/users'],
    'send verification' => ['POST', '/api/send-verify-email', '/api/email-verification'],
    'verify email' => ['GET', '/api/verify-email/999999', '/api/email-verification/{id}'],
    'add family member' => ['POST', '/api/add-family-member', '/api/family-members'],
    'accept family' => ['POST', '/api/family/1/accept', '/api/family-members/{id}/accept'],
    'reject family' => ['POST', '/api/family/1/reject', '/api/family-members/{id}/reject'],
    'delete family' => ['DELETE', '/api/family/1', '/api/family-members/{id}'],
    'users for center' => ['GET', '/api/users-for-center', '/api/users/lookup'],
    'show user' => ['GET', '/api/user/1', '/api/users/{id}'],
    'update user' => ['POST', '/api/update-user/999999', '/api/users/{id}'],
    'check password' => ['POST', '/api/check-password-user/1', '/api/users/{id}/password/check'],
    'list users' => ['GET', '/api/users', '/api/dashboard/users'],
    'user options' => ['GET', '/api/users-with-selected-data', '/api/dashboard/users/options'],
    'active ids' => ['GET', '/api/get-public-users-ids', '/api/dashboard/users/active-ids'],
    'all ids' => ['GET', '/api/users-ids', '/api/dashboard/users/ids'],
    'count' => ['GET', '/api/users-count', '/api/dashboard/users/count'],
    'search' => ['POST', '/api/search-for-user-by-name', '/api/dashboard/users/search'],
    'delete user' => ['DELETE', '/api/delete-user/999999', '/api/dashboard/users/{id}'],
]);

// Regression: a matching password answered 500 because the success response passed
// its message where the status code goes.
it('answers 200 when the password matches', function () {
    $user = User::factory()->create();

    actingAsAccount($user)->postJson("/api/users/{$user->id}/password/check", ['password' => 'password'])
        ->assertOk()
        ->assertJsonPath('data.Message', 'Password is Correct');
});
