<?php

use App\Models\Organization;
use App\Models\User;

it('does not let a user edit someone else', function () {
    $target = User::factory()->create(['name' => 'Original name']);

    actingAsAccount(User::factory()->create())
        ->postJson("/api/update-user/{$target->id}", ['name' => 'Changed name'])
        ->assertForbidden();

    expect($target->fresh()->name)->toBe('Original name');
});

it('ignores role and status when a user edits their own account', function () {
    $user = User::factory()->create();

    actingAsAccount($user)
        ->postJson("/api/update-user/{$user->id}", ['role' => 'admin', 'status' => 'active', 'country' => 'OM'])
        ->assertOk();

    expect($user->fresh())->role->toBe('user')->country->toBe('OM');
});

it('lets an admin change a user role', function () {
    $user = User::factory()->create();

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson("/api/update-user/{$user->id}", ['role' => 'admin'])
        ->assertOk();

    expect($user->fresh()->role)->toBe('admin');
});

it('does not let an organization edit or delete another organization', function () {
    $target = Organization::factory()->create();
    $caller = Organization::factory()->create();

    actingAsAccount($caller)
        ->postJson("/api/update-organization/{$target->id}", ['title' => 'Taken over'])
        ->assertForbidden();
    actingAsAccount($caller)
        ->deleteJson("/api/delete-organization/{$target->id}")
        ->assertForbidden();

    expect(Organization::find($target->id)->title)->not->toBe('Taken over');
});

it('ignores admin-only fields when an organization edits itself', function () {
    $organization = Organization::factory()->create(['status' => 'under_review', 'rating' => 0]);

    actingAsAccount($organization)
        ->postJson("/api/update-organization/{$organization->id}", ['status' => 'published', 'rating' => 5])
        ->assertOk();

    expect($organization->fresh())->status->toBe('under_review')->rating->toEqual(0);
});

it('checks a password only for the signed-in account', function (string $uri) {
    $user = User::factory()->create();
    $organization = Organization::factory()->create();

    actingAsAccount(User::factory()->create())
        ->postJson(sprintf($uri, $user->id, $organization->id), ['password' => 'password'])
        ->assertForbidden();
})->with([
    'user' => ['/api/users/%1$d/password/check'],
    'organization' => ['/api/organizations/%2$d/password-check'],
]);
