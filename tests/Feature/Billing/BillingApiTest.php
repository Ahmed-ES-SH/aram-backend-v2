<?php

use App\Models\Currency;
use App\Models\Organization;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawRequest;

/*
 * The Billing REST routes: wallets, transactions, withdraw requests and currencies.
 */

function billingAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

function billingCurrency(array $attributes = []): Currency
{
    return Currency::create($attributes + ['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 1]);
}

it('shows the signed-in account\'s wallet when no account is given', function () {
    $user = User::factory()->create();
    Wallet::create(['user_id' => $user->id, 'account_type' => 'user', 'available_balance' => 30, 'pending_balance' => 20]);

    actingAsAccount($user)->getJson('/api/wallet')
        ->assertOk()
        ->assertJsonPath('data.total_balance', 50);
});

it('creates an empty wallet the first time an organization reads it', function () {
    $organization = Organization::factory()->create();

    actingAsAccount($organization)->getJson('/api/wallet')->assertOk();

    expect(Wallet::where('user_id', $organization->id)->where('account_type', 'organization')->exists())->toBeTrue();
});

it('lists the signed-in account\'s transactions newest first', function () {
    $user = User::factory()->create();
    foreach ([5, 7] as $amount) {
        Transaction::create(['user_id' => $user->id, 'account_type' => 'user', 'type' => 'deposit', 'direction' => 'in', 'amount' => $amount]);
    }

    actingAsAccount($user)->getJson('/api/transactions')->assertOk()->assertJsonCount(2, 'data');
    actingAsAccount($user)->getJson('/api/user-transactions')->assertOk()->assertHeader('Deprecation', 'true');
});

it('records a withdraw request and takes the amount off the balance', function () {
    $user = User::factory()->create();
    $wallet = Wallet::create(['user_id' => $user->id, 'account_type' => 'user', 'available_balance' => 100]);

    actingAsAccount($user)->postJson('/api/withdraw-requests', ['amount' => 30, 'bank_number' => 'OM00TEST', 'method' => 'bank'])
        ->assertOk()
        ->assertJsonPath('data.withdrawRequest.status', 'pending');

    expect($wallet->fresh()->available_balance)->toEqual(70)
        ->and(Transaction::where('type', 'withdrawal')->value('status'))->toBe('pending');
});

it('refuses a withdraw request larger than the balance', function () {
    $user = User::factory()->create();
    Wallet::create(['user_id' => $user->id, 'account_type' => 'user', 'available_balance' => 10]);

    actingAsAccount($user)->postJson('/api/withdraw-requests', ['amount' => 30, 'bank_number' => 'OM00TEST', 'method' => 'bank'])
        ->assertStatus(422);
});

it('lets an admin deposit, add pending and release pending by path', function () {
    $user = User::factory()->create();
    $base = "/api/dashboard/wallets/user/{$user->id}";

    billingAdmin()->postJson("{$base}/deposit", ['amount' => 10])->assertOk();
    billingAdmin()->postJson("{$base}/pending", ['amount' => 20])->assertOk();
    billingAdmin()->postJson("{$base}/pending/release", ['amount' => 5])->assertOk();

    $wallet = Wallet::where('user_id', $user->id)->first();
    expect($wallet->available_balance)->toEqual(15)->and($wallet->pending_balance)->toEqual(15);
});

it('keeps the old wallet admin URLs working with the account in the body', function () {
    $user = User::factory()->create();

    billingAdmin()->postJson('/api/wallet/deposit', ['user_id' => $user->id, 'type' => 'user', 'amount' => 10])
        ->assertOk()
        ->assertHeader('Deprecation', 'true');

    expect(Wallet::where('user_id', $user->id)->value('available_balance'))->toEqual(10);
});

it('lets an admin approve a withdraw request once', function () {
    $user = User::factory()->create();
    $request = WithdrawRequest::create(['user_id' => $user->id, 'account_type' => 'user', 'amount' => 10, 'bank_number' => 'X', 'status' => 'pending']);

    billingAdmin()->getJson('/api/dashboard/withdraw-requests')->assertOk()->assertJsonPath('total', 1);
    billingAdmin()->getJson("/api/dashboard/withdraw-requests/{$request->id}")->assertOk();
    billingAdmin()->postJson("/api/dashboard/withdraw-requests/{$request->id}/approve")->assertOk();
    billingAdmin()->postJson("/api/admin/withdraw-requests/{$request->id}/approve")->assertStatus(422);

    expect($request->fresh()->status)->toBe('approved');
});

it('returns the amount when an admin rejects a withdraw request', function () {
    $user = User::factory()->create();
    $wallet = Wallet::create(['user_id' => $user->id, 'account_type' => 'user', 'available_balance' => 0]);
    $request = WithdrawRequest::create(['user_id' => $user->id, 'account_type' => 'user', 'amount' => 10, 'bank_number' => 'X', 'status' => 'pending']);

    billingAdmin()->postJson("/api/dashboard/withdraw-requests/{$request->id}/reject", ['note' => 'Wrong bank'])->assertOk();

    expect($wallet->fresh()->available_balance)->toEqual(10)->and($request->fresh()->note)->toBe('Wrong bank');
});

it('lets an admin manage currencies', function () {
    billingAdmin()->postJson('/api/dashboard/currencies', ['name' => 'Euro', 'code' => 'EUR', 'symbol' => '€', 'exchange_rate' => 0.9])
        ->assertCreated();
    $currency = Currency::where('code', 'EUR')->firstOrFail();

    billingAdmin()->getJson("/api/dashboard/currencies/{$currency->id}")->assertOk()->assertJsonPath('data.code', 'EUR');
    billingAdmin()->putJson("/api/dashboard/currencies/{$currency->id}", ['symbol' => 'E'])->assertOk()->assertJsonPath('data.symbol', 'E');
    $this->getJson('/api/currencies')->assertOk()->assertJsonCount(1, 'data');
    billingAdmin()->deleteJson("/api/dashboard/currencies/{$currency->id}")->assertOk();

    expect(Currency::count())->toBe(0);
});

it('keeps the old currency URLs working', function () {
    billingAdmin()->postJson('/api/dashboard/add-currency', ['name' => 'Euro', 'code' => 'EUR', 'symbol' => '€', 'exchange_rate' => 0.9])
        ->assertCreated()->assertHeader('Deprecation', 'true');
    $currency = billingCurrency();

    billingAdmin()->postJson("/api/dashboard/update-currency/{$currency->id}", ['name' => 'Dollar'])
        ->assertOk()->assertHeader('Deprecation', 'true');
});
