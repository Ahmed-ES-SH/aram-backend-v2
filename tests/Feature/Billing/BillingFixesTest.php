<?php

use App\Models\User;

/*
 * Regression tests for the Billing bugs fixed in Phase 8.
 */

it('answers 422, not 500, when a wallet query has only half an account', function () {
    actingAsAccount(User::factory()->create())->getJson('/api/wallet?user_id=1')->assertStatus(422);
    actingAsAccount(User::factory()->create())->getJson('/api/user-transactions?type=user')->assertStatus(422);
});
