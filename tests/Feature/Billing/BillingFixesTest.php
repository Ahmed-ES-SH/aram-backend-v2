<?php

use App\Models\Currency;
use App\Models\User;
use App\Models\Wallet;

/*
 * Regression tests for the Billing bugs fixed in Phase 8.
 */

it('answers 422, not 500, when a wallet query has only half an account', function () {
    actingAsAccount(User::factory()->create())->getJson('/api/wallet?user_id=1')->assertStatus(422);
    actingAsAccount(User::factory()->create())->getJson('/api/user-transactions?type=user')->assertStatus(422);
});

it('answers 422, not 500, when releasing more than the pending balance', function () {
    $user = User::factory()->create();
    Wallet::create(['user_id' => $user->id, 'account_type' => 'user', 'pending_balance' => 5]);

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson('/api/wallet/release-pending', ['user_id' => $user->id, 'type' => 'user', 'amount' => 10])
        ->assertStatus(422);
});

it('answers 404, not 500, for a currency that does not exist', function () {
    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson('/api/dashboard/currencies/999')->assertNotFound();
});

it('refuses to rename a currency code to one that is already taken', function () {
    Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 1]);
    $euro = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'symbol' => '€', 'exchange_rate' => 0.9]);
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $admin->postJson("/api/dashboard/update-currency/{$euro->id}", ['code' => 'USD'])->assertStatus(422);
    $admin->postJson("/api/dashboard/update-currency/{$euro->id}", ['code' => 'EUR', 'name' => 'Euro'])->assertOk();
});
