<?php

use App\Models\Organization;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawRequest;

/*
 * Wallet access and money integrity: each account reads only its own wallet, and a user and an
 * organization that share an id keep separate balances.
 */

function sharedIdAccounts(): array
{
    return [User::factory()->create(['id' => 500]), Organization::factory()->create(['id' => 500])];
}

it('refuses another account\'s wallet and transactions to a non-admin', function (string $uri) {
    $other = User::factory()->create();

    actingAsAccount(User::factory()->create())->getJson("{$uri}?user_id={$other->id}&type=user")->assertForbidden();
    // An admin gets through; an empty transaction list answers 404 by design.
    $status = actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson("{$uri}?user_id={$other->id}&type=user")->status();
    expect($status)->toBeIn([200, 404]);
})->with(['/api/wallet', '/api/user-transactions']);

it('withdraws from the user\'s own wallet, not the organization with the same id', function () {
    [$user, $organization] = sharedIdAccounts();
    $organizationWallet = Wallet::create(['user_id' => 500, 'account_type' => 'organization', 'available_balance' => 100]);
    $userWallet = Wallet::create(['user_id' => 500, 'account_type' => 'user', 'available_balance' => 0]);

    actingAsAccount($user)->postJson('/api/withdraw-requests', ['amount' => 50, 'bank_number' => 'X', 'method' => 'bank'])
        ->assertStatus(422);

    expect($organizationWallet->fresh()->available_balance)->toEqual(100)
        ->and($userWallet->fresh()->available_balance)->toEqual(0);
});

it('credits an admin deposit for an organization to an organization wallet', function () {
    [, $organization] = sharedIdAccounts();
    Wallet::create(['user_id' => 500, 'account_type' => 'user']);

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson('/api/dashboard/wallets/organization/500/deposit', ['amount' => 25])->assertOk();

    expect(Wallet::where('user_id', 500)->where('account_type', 'organization')->value('available_balance'))->toEqual(25)
        ->and(Wallet::where('user_id', 500)->where('account_type', 'user')->value('available_balance'))->toEqual(0);
});

it('returns a rejected organization withdrawal to the organization', function () {
    sharedIdAccounts();
    $userWallet = Wallet::create(['user_id' => 500, 'account_type' => 'user']);
    $organizationWallet = Wallet::create(['user_id' => 500, 'account_type' => 'organization']);
    $request = WithdrawRequest::create(['user_id' => 500, 'account_type' => 'organization', 'amount' => 30, 'bank_number' => 'X', 'status' => 'pending']);

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson("/api/dashboard/withdraw-requests/{$request->id}/reject")->assertOk();

    expect($organizationWallet->fresh()->available_balance)->toEqual(30)
        ->and($userWallet->fresh()->available_balance)->toEqual(0);
});

it('shows the organization, not the user with the same id, on an organization withdrawal', function () {
    [, $organization] = sharedIdAccounts();
    $request = WithdrawRequest::create(['user_id' => 500, 'account_type' => 'organization', 'amount' => 30, 'bank_number' => 'X', 'status' => 'pending']);
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $admin->getJson('/api/dashboard/withdraw-requests')->assertJsonPath('data.0.user.email', $organization->email);
    $admin->getJson("/api/dashboard/withdraw-requests/{$request->id}")->assertJsonPath('user.email', $organization->email);
});
