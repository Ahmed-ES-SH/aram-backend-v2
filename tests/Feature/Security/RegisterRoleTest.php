<?php

use App\Models\User;

/*
 * POST /api/register is public. Picking a role must need a signed-in admin.
 */

function registrationPayload(array $overrides = []): array
{
    return $overrides + [
        'name' => 'New Person',
        'email' => 'new.person@example.test',
        'password' => 'secret-password',
        'phone' => '0123456789',
        'gender' => 'male',
        'birth_date' => '1990-01-01',
    ];
}

it('refuses an admin role from a public sign-up', function (string $role) {
    $this->postJson('/api/register', registrationPayload(['role' => $role]))
        ->assertUnprocessable();

    expect(User::where('email', 'new.person@example.test')->exists())->toBeFalse();
})->with(['admin', 'super_admin']);

it('gives a public sign-up the user role', function () {
    $this->postJson('/api/register', registrationPayload())->assertSuccessful();

    expect(User::where('email', 'new.person@example.test')->value('role'))->toBe('user');
});

it('lets a signed-in admin create an admin', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/register', registrationPayload(['role' => 'admin']))
        ->assertSuccessful();

    expect(User::where('email', 'new.person@example.test')->value('role'))->toBe('admin');
});
