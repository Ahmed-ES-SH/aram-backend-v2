<?php

use App\Models\Organization;
use App\Models\Promoter;
use App\Models\PromotionActivity;
use App\Models\User;
use App\Services\Auth\EmailVerificationTokenService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/*
 * Ways back into an account, and what identifies one. Regression tests for group 3 of
 * docs/BUG_FIX_PLAN_2.md.
 */

function mailedResetCode(string $email): string
{
    Mail::fake();
    test()->postJson('/api/auth/password/reset-code', ['email' => $email])->assertOk();

    return (string) Mail::queued(App\Mail\SendOTPCode::class)->sole()->otp;
}

it('resets the password of an organization and signs its devices out (AUTH-104)', function () {
    $organization = Organization::factory()->create(['email' => 'clinic@example.com']);
    $organization->createToken('old device');
    $reset = ['email' => 'clinic@example.com', 'otp' => mailedResetCode('clinic@example.com'), 'password' => 'new-password-1'];

    $this->postJson('/api/auth/password/reset-code/verify', $reset)->assertOk();
    $this->postJson('/api/auth/password/reset', $reset)->assertOk();

    expect($organization->tokens()->count())->toBe(0);
    $this->postJson('/api/auth/login', ['login' => 'clinic@example.com', 'password' => 'new-password-1'])->assertOk()->assertJsonPath('type', 'organization');
});

it('resets the user when a user and an organization share an email, as sign-in does', function () {
    $user = User::factory()->create(['email' => 'both@example.com']);
    $organization = Organization::factory()->create(['email' => 'both@example.com']);

    $this->postJson('/api/auth/password/reset', [
        'email' => 'both@example.com', 'otp' => mailedResetCode('both@example.com'), 'password' => 'new-password-1',
    ])->assertOk();

    expect(Hash::check('new-password-1', $user->refresh()->password))->toBeTrue()
        ->and(Hash::check('new-password-1', $organization->refresh()->password))->toBeFalse();
});

it('answers a code for a deleted account like a wrong one', function () {
    $user = User::factory()->create(['email' => 'gone@example.com']);
    $code = mailedResetCode('gone@example.com');
    $user->delete();

    $this->postJson('/api/auth/password/reset', ['email' => 'gone@example.com', 'otp' => $code, 'password' => 'new-password-1'])
        ->assertStatus(400);
});

it('answers a wrong code the same for a known and an unknown email (AUTH-102)', function (string $uri) {
    User::factory()->create(['email' => 'known@example.com']);
    $answerFor = fn (string $email) => $this->postJson($uri, ['email' => $email, 'otp' => '000000', 'password' => 'new-password-1']);

    $known = $answerFor('known@example.com');
    $unknown = $answerFor('nobody@example.com');

    expect([$unknown->status(), $unknown->json()])->toBe([$known->status(), $known->json()]);
})->with(['/api/auth/password/reset-code/verify', '/api/auth/password/reset']);

it('keeps the verification when only the case of the email changes (USER-107)', function (string $newEmail, bool $verified, int $mails) {
    Mail::fake();
    $user = User::factory()->create(['email' => 'Ali@example.com', 'email_verified_at' => now()]);

    actingAsAccount($user)->putJson("/api/users/{$user->id}", ['email' => $newEmail, 'current_password' => 'password'])->assertOk();

    expect($user->refresh()->email)->toBe($newEmail)->and($user->email_verified_at !== null)->toBe($verified);
    Mail::assertQueuedCount($mails);
})->with([
    'case only' => ['ali@example.com', true, 0],
    'another address' => ['aly@example.com', false, 2],
]);

it('takes only a phone that can sign in for an organization (AUTH-103)', function (string $phone, int $status) {
    $organization = Organization::factory()->create();

    actingAsAccount($organization)->putJson("/api/organizations/{$organization->id}", ['phone_number' => $phone])->assertStatus($status);
    $this->postJson('/api/auth/login', ['login' => $phone, 'password' => 'password'])->assertStatus($status);
})->with([
    'eight digits' => ['24123456', 200],
    'with a plus' => ['+96824123456', 200],
    'seven digits' => ['2412345', 422],
    'with spaces' => ['+968 2412 3456', 422],
]);

it('refuses an unusable phone at both organization sign-ups (AUTH-103)', function (string $method, string $uri, bool $asAdmin) {
    if ($asAdmin) {
        actingAsAccount(User::factory()->create(['role' => 'admin']));
    }

    $this->json($method, $uri, ['phone_number' => '2412 3456'])->assertUnprocessable()->assertJsonValidationErrorFor('phone_number');
})->with([
    'sign-up' => ['POST', '/api/organizations/sign-up', false],
    'admin' => ['POST', '/api/dashboard/organizations', true],
]);

it('lets an organization with an old unusable phone save its other fields (AUTH-103)', function () {
    $organization = Organization::factory()->create(['phone_number' => '2412 3456']);

    actingAsAccount($organization)
        ->putJson("/api/organizations/{$organization->id}", ['phone_number' => '2412 3456', 'title' => 'New title'])->assertOk();

    expect($organization->refresh()->title)->toBe('New title');
});

it('counts a referred sign-up when the member verifies, not a purchase they made (MKT-201)', function () {
    $promoter = User::factory()->create();
    Promoter::forceCreate(['promoter_id' => $promoter->id, 'promoter_type' => 'user', 'referral_code' => 'FRIEND', 'status' => 'active']);
    $member = User::factory()->create(['email_verified_at' => null]);
    foreach (['purchase', 'signup'] as $type) {
        PromotionActivity::create([
            'promoter_id' => $promoter->id, 'promoter_type' => 'user', 'activity_type' => $type, 'ref_code' => 'FRIEND',
            'member_id' => $member->id, 'member_type' => 'user', 'is_active' => false,
        ]);
    }

    $token = app(EmailVerificationTokenService::class)->issue($member);
    $this->get("/api/email-verification/{$member->id}?account_type=user&token={$token}")->assertRedirect();

    expect(PromotionActivity::where('is_active', true)->pluck('activity_type')->all())->toBe(['signup']);
});

it('shows admins the promoter\'s new totals right after a referred member verifies (MKT-203)', function () {
    $promoter = User::factory()->create();
    Promoter::forceCreate(['promoter_id' => $promoter->id, 'promoter_type' => 'user', 'referral_code' => 'FRIEND', 'status' => 'active']);
    $member = User::factory()->create(['email_verified_at' => null]);
    PromotionActivity::create([
        'promoter_id' => $promoter->id, 'promoter_type' => 'user', 'activity_type' => 'signup', 'ref_code' => 'FRIEND',
        'member_id' => $member->id, 'member_type' => 'user', 'is_active' => false, 'commission_amount' => 1.5,
    ]);

    $token = app(EmailVerificationTokenService::class)->issue($member);
    $this->get("/api/email-verification/{$member->id}?account_type=user&token={$token}")->assertRedirect();

    expect(Promoter::sole())->total_signups->toBe(1)->total_earnings->toEqual(1.5);
});

it('counts an organization and a user with the same id apart in a rate limit (ADM-101)', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $organization = Organization::factory()->create();
    DB::table('organizations')->where('id', $organization->id)->update(['id' => $admin->id]);
    $organization = Organization::findOrFail($admin->id);

    actingAsAccount($organization);
    foreach (range(1, 300) as $call) {
        $this->getJson('/api/dashboard/withdraw-requests')->assertForbidden();
    }

    $this->getJson('/api/dashboard/withdraw-requests')->assertTooManyRequests();
    actingAsAccount($admin)->getJson('/api/dashboard/withdraw-requests')->assertOk();
});

it('lists the accounts that cannot sign in and cleans only the phones it may (AUTH-101, AUTH-103)', function () {
    User::factory()->create(['email' => 'both@example.com', 'phone' => '96824000000']);
    Organization::factory()->create(['email' => 'both@example.com', 'phone_number' => '24111111']);
    $cleanable = Organization::factory()->create(['phone_number' => '2412-34 56']);
    $taken = Organization::factory()->create(['phone_number' => '968 24000000']);
    $phones = fn () => [$cleanable->refresh()->phone_number, $taken->refresh()->phone_number];

    $this->artisan('accounts:report-sign-in-problems')->expectsOutputToContain('1 organizations share')->assertSuccessful();
    expect($phones())->toBe(['2412-34 56', '968 24000000']);

    $this->artisan('accounts:report-sign-in-problems --fix-phones')->assertSuccessful();
    expect($phones())->toBe(['24123456', '968 24000000']);
});
