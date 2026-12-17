<?php

use App\Models\User;
use App\Models\Wallet;

it('withdraws from the signed-in user\'s wallet, ignoring user_id in the body', function () {
    $caller = User::factory()->create();
    $victim = User::factory()->create();
    $callerWallet = Wallet::create(['user_id' => $caller->id, 'account_type' => 'user', 'available_balance' => 100]);
    $victimWallet = Wallet::create(['user_id' => $victim->id, 'account_type' => 'user', 'available_balance' => 100]);

    actingAsAccount($caller)->postJson('/api/wallet/withdraw', [
        'user_id' => $victim->id,
        'type' => 'user',
        'amount' => 40,
        'bank_number' => 'OM00TEST',
        'method' => 'bank',
    ])->assertOk();

    expect($callerWallet->fresh()->available_balance)->toEqual(60)
        ->and($victimWallet->fresh()->available_balance)->toEqual(100);
});
