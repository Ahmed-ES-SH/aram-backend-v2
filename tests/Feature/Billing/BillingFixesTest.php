<?php

use App\Models\Currency;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawRequest;

/*
 * Regression tests for the Billing bugs fixed in Phase 8 and in docs/INTEGRATION_BUGS_PLAN.md.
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

it('keeps one default currency (BILL-3)', function () {
    $dollar = Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 1, 'is_default' => true]);
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $admin->postJson('/api/dashboard/currencies', ['name' => 'Rial', 'code' => 'OMR', 'symbol' => 'ر.ع', 'exchange_rate' => 0.38, 'is_default' => true])
        ->assertCreated()
        ->assertJsonPath('data.is_default', true);

    expect($dollar->refresh()->is_default)->toBeFalse();
});

it('leaves the default currency alone when another field of a currency changes (BILL-3)', function () {
    $dollar = Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 1, 'is_default' => true]);
    $euro = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'symbol' => '€', 'exchange_rate' => 0.9]);

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->putJson("/api/dashboard/currencies/{$euro->id}", ['name' => 'Euros', 'is_default' => false])->assertOk();

    expect($dollar->refresh()->is_default)->toBeTrue();
});

it('answers 422, not 500, for a null default flag (BILL-3)', function () {
    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson('/api/dashboard/currencies', ['name' => 'Rial', 'code' => 'OMR', 'symbol' => 'R', 'exchange_rate' => 0.38, 'is_default' => null])
        ->assertStatus(422);
});

it('answers 422, not 500, for a rejection note that is not text (BILL-2)', function () {
    $request = WithdrawRequest::create(['user_id' => 1, 'account_type' => 'user', 'amount' => 10, 'bank_number' => 'X', 'status' => 'pending']);

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson("/api/dashboard/withdraw-requests/{$request->id}/reject", ['note' => ['a']])->assertStatus(422);

    expect($request->refresh()->status)->toBe('pending');
});

it('filters withdraw requests by one account, not by an id two accounts share (BILL-5)', function () {
    foreach (['user', 'organization'] as $type) {
        WithdrawRequest::create(['user_id' => 7, 'account_type' => $type, 'amount' => 10, 'bank_number' => 'X', 'status' => 'pending']);
    }
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $admin->getJson('/api/dashboard/withdraw-requests?user_id=7&account_type=organization')
        ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.account_type', 'organization');
    $admin->getJson('/api/dashboard/withdraw-requests?user_id=7')->assertStatus(422);
    $admin->getJson('/api/dashboard/withdraw-requests?status=lost')->assertStatus(422);
});

it('answers in the language of the request (BILL-8)', function () {
    actingAsAccount(User::factory()->create())
        ->postJson('/api/withdraw-requests', ['amount' => 30, 'bank_number' => 'OM00TEST', 'method' => 'bank'], ['Accept-Language' => 'ar'])
        ->assertStatus(422)
        ->assertJsonPath('message', 'الرصيد غير كاف');
});
