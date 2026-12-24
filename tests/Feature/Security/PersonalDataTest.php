<?php

use App\Models\FamilyMember;
use App\Models\Organization;
use App\Models\User;

describe('USERS-1: the user lookup', function () {
    it('refuses ordinary users', function () {
        actingAsAccount(User::factory()->create())->getJson('/api/users/lookup?query=abc')->assertForbidden();
    });

    it('does not treat % as a wildcard', function () {
        User::factory()->count(3)->create(['role' => 'user']);

        actingAsAccount(Organization::factory()->create())->getJson('/api/users/lookup?query=%25%25%25')->assertNotFound();
    });

    it('shows email and phone only for an exact match', function () {
        User::factory()->create(['role' => 'user', 'name' => 'Samira Ali', 'email' => 'samira@example.com', 'phone' => '0501112222']);
        $organization = Organization::factory()->create();

        $byName = actingAsAccount($organization)->getJson('/api/users/lookup?query=Samira')->assertOk()->json('data.0');
        $byEmail = actingAsAccount($organization)->getJson('/api/users/lookup?query=samira@example.com')->assertOk()->json('data.0');

        expect($byName)->not->toHaveKeys(['email', 'phone'])->toHaveKey('name')
            ->and($byEmail)->toHaveKeys(['email', 'phone']);
    });

    it('needs at least 3 characters', function () {
        actingAsAccount(Organization::factory()->create())->getJson('/api/users/lookup?query=ab')->assertUnprocessable();
    });
});

describe('USERS-3: family requests', function () {
    it('shows only name and picture of the other person until the request is accepted', function () {
        $me = User::factory()->create();
        $target = User::factory()->create(['phone' => '0999888777', 'birth_date' => '1990-01-02']);

        $response = actingAsAccount($me)->postJson('/api/family-members', ['family_member_id' => $target->id])->assertCreated();

        expect(json_encode($response->json()))->not->toContain('0999888777')->not->toContain('1990-01-02');
        $listed = actingAsAccount($me)->getJson('/api/family-members')->assertOk()->json('data.0.member');
        expect($listed)->not->toHaveKeys(['phone', 'birth_date']);
    });

    it('shows the full profile once the request is accepted', function () {
        $me = User::factory()->create();
        $relative = User::factory()->create(['phone' => '0999888777']);
        FamilyMember::create(['user_id' => $me->id, 'family_member_id' => $relative->id, 'status' => 'accepted']);

        expect(actingAsAccount($me)->getJson('/api/family-members')->assertOk()->json('data.0.member.phone'))->toBe('0999888777');
    });

    it('limits how many requests one user can send', function () {
        $me = User::factory()->create();

        foreach (User::factory()->count(10)->create() as $target) {
            actingAsAccount($me)->postJson('/api/family-members', ['family_member_id' => $target->id]);
        }

        actingAsAccount($me)->postJson('/api/family-members', ['family_member_id' => User::factory()->create()->id])->assertTooManyRequests();
    });
});

describe('ORG-3: the public organization profile', function () {
    it('hides sign-in activity and internal fields from the public', function () {
        $organization = Organization::factory()->create(['status' => 'published', 'failed_attempts' => 3, 'last_login_at' => now()]);

        $profile = $this->getJson("/api/organizations/{$organization->id}")->assertOk()->json('data');

        expect($profile)->not->toHaveKeys(['failed_attempts', 'last_login_at', 'last_seen_at', 'user_id', 'email_verified_at'])
            ->toHaveKeys(['title', 'description']);
    });

    it('hides them in the public list too', function () {
        Organization::factory()->create(['status' => 'published', 'failed_attempts' => 3, 'last_login_at' => now()]);

        $listed = $this->getJson('/api/organizations')->assertOk()->json('data.0');

        expect($listed)->not->toHaveKeys(Organization::PRIVATE_PROFILE_FIELDS)->toHaveKeys(['title', 'description']);
    });

    it('still shows them to the organization itself', function () {
        $organization = Organization::factory()->create(['status' => 'published', 'failed_attempts' => 3]);

        expect(actingAsAccount($organization)->getJson("/api/organizations/{$organization->id}")->json('data.failed_attempts'))->toBe(3);
    });
});

it('USERS-4: refuses a second account with the same ID number', function () {
    $signUp = fn (string $n, string $id) => [
        'name' => "person $n", 'email' => "p$n@example.com", 'password' => 'long-enough-1',
        'phone' => '050123456'.$n, 'gender' => 'male', 'birth_date' => '1990-01-01', 'id_number' => $id,
    ];

    $this->postJson('/api/users', $signUp('1', '12345678'))->assertCreated();
    $this->postJson('/api/users', $signUp('2', '1234 5678'))->assertUnprocessable()->assertJsonValidationErrorFor('id_number');
});
