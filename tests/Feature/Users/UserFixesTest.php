<?php

use App\Mail\VerifyEmail;
use App\Models\FamilyMember;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

/*
 * Regression tests for the Users bugs in docs/INTEGRATION_BUGS_PLAN.md.
 */

it('accepts a profile form that sends the current name, email and phone back', function () {
    $user = User::factory()->create(['phone' => '0123456789']);

    actingAsAccount($user)->putJson("/api/users/{$user->id}", [
        'name' => $user->name, 'email' => $user->email, 'phone' => '0123456789', 'country' => 'OM',
    ])->assertOk()->assertJsonPath('data.country', 'OM');
});

it('refuses a name that another user has', function () {
    [$user, $other] = User::factory()->count(2)->create();

    actingAsAccount($user)->putJson("/api/users/{$user->id}", ['name' => $other->name])->assertUnprocessable();
});

it('returns the location in one form on every route', function (string $sent, mixed $returned) {
    $user = User::factory()->create();

    actingAsAccount($user)->putJson("/api/users/{$user->id}", ['location' => $sent])->assertOk()->assertJsonPath('data.location', $returned);
    actingAsAccount($user)->getJson("/api/users/{$user->id}")->assertJsonPath('data.location', $returned);
    actingAsAccount($user)->getJson('/api/auth/me')->assertJsonFragment(['location' => $returned]);
})->with([
    'an object' => ['{"address":"Muscat"}', ['address' => 'Muscat']],
    'plain text' => ['Al Khuwair, Muscat', 'Al Khuwair, Muscat'],
]);

it('reads a location that was saved encoded twice', function () {
    $user = User::factory()->create();
    DB::table('users')->where('id', $user->id)->update(['location' => json_encode('{"address":"Muscat"}')]);

    expect($user->fresh()->location)->toBe(['address' => 'Muscat']);
});

it('does not let a user set is_signed', function () {
    $user = User::factory()->create(['is_signed' => false]);

    actingAsAccount($user)->putJson("/api/users/{$user->id}", ['is_signed' => 7, 'country' => 'OM'])->assertOk();

    expect($user->fresh()->is_signed)->not->toBe(7);
});

it('deletes the old picture when a new one is uploaded, and keeps it when the field is empty', function () {
    File::ensureDirectoryExists(public_path('images/users'));
    File::put($old = public_path('images/users/regression_old.png'), 'x');
    $user = User::factory()->create(['image' => 'http://localhost/images/users/regression_old.png']);

    actingAsAccount($user)->putJson("/api/users/{$user->id}", ['image' => null])->assertOk();
    expect($user->fresh()->image)->toEndWith('regression_old.png');

    $image = actingAsAccount($user)->post("/api/users/{$user->id}", ['_method' => 'PUT', 'image' => UploadedFile::fake()->image('new.png')], ['Accept' => 'application/json'])
        ->assertOk()->json('data.image');
    File::delete(public_path(parse_url($image, PHP_URL_PATH)));

    expect($image)->toContain('/images/users/new_')->and(File::exists($old))->toBeFalse();
});

it('lets an admin give the super_admin role on update', function () {
    $user = User::factory()->create();

    actingAsAccount(User::factory()->create(['role' => 'admin']))->putJson("/api/users/{$user->id}", ['role' => 'super_admin'])->assertOk();

    expect($user->fresh()->role)->toBe('super_admin');
});

it('answers 422, not 500, for a null to-do priority', function () {
    $user = User::factory()->create();
    $todo = Todo::create(['user_id' => $user->id, 'title' => 'Call', 'priority' => 'low', 'is_completed' => false]);

    actingAsAccount($user)->putJson("/api/todos/{$todo->id}", ['priority' => null])->assertUnprocessable();
});

it('shows who sent a pending family request', function () {
    [$sender, $recipient] = User::factory()->count(2)->create();
    FamilyMember::create(['user_id' => $sender->id, 'family_member_id' => $recipient->id, 'status' => 'pending']);

    $user = actingAsAccount($recipient)->getJson('/api/family-members/pending')->assertOk()->json('data.0.user');

    expect($user)->toBe(['id' => $sender->id, 'name' => $sender->name, 'image' => $sender->image]);
});

it('allows a new family request only once the last one was rejected', function (string $status, int $answer) {
    [$sender, $recipient] = User::factory()->count(2)->create();
    FamilyMember::create(['user_id' => $sender->id, 'family_member_id' => $recipient->id, 'status' => $status]);

    actingAsAccount($sender)->postJson('/api/family-members', ['family_member_id' => $recipient->id])->assertStatus($answer);
})->with([
    'rejected' => ['rejected', 201],
    'pending' => ['pending', 422],
    'accepted' => ['accepted', 422],
]);

it('refuses a family request to yourself in the language asked for', function (string $language, string $message) {
    $user = User::factory()->create();

    actingAsAccount($user)->postJson('/api/family-members', ['family_member_id' => $user->id], ['Accept-Language' => $language])
        ->assertUnprocessable()
        ->assertJsonPath('errors.family_member_id.0', $message);
})->with([
    'English' => ['en', 'You cannot add yourself as a family member.'],
    'Arabic' => ['ar', 'لا يمكنك إضافة نفسك كأحد أفراد العائلة.'],
]);

it('answers a deleted family link with its message', function () {
    [$sender, $recipient] = User::factory()->count(2)->create();
    $link = FamilyMember::create(['user_id' => $sender->id, 'family_member_id' => $recipient->id, 'status' => 'pending']);

    actingAsAccount($sender)->deleteJson("/api/family-members/{$link->id}", [], ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertExactJson(['data' => [], 'message' => 'Family relation or request deleted successfully.']);
});

it('answers a verification request the same way whether or not the email has an account', function () {
    Mail::fake();
    $unverified = User::factory()->unverified()->create();
    $verified = User::factory()->create();

    $answers = collect([$unverified->email, $verified->email, 'nobody@example.com'])
        ->map(fn (string $email) => $this->postJson('/api/email-verification', ['email' => $email])->assertOk()->json());

    expect($answers->unique())->toHaveCount(1);
    Mail::assertQueued(VerifyEmail::class, 1);
});

it('limits sign-ups from one address', function () {
    foreach (range(1, 5) as $try) {
        $this->postJson('/api/users', [])->assertUnprocessable();
    }

    $this->postJson('/api/users', [])->assertTooManyRequests();
});
