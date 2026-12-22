<?php

use App\Models\Wallet;
use App\Models\WithdrawRequest;
use App\Services\Billing\WithdrawRequestService;
use Illuminate\Database\UniqueConstraintViolationException;

/*
 * Billing data integrity (Phase 3 of docs/PERFORMANCE_SECURITY_PLAN.md).
 */

function pendingWithdrawal(float $amount): WithdrawRequest
{
    Wallet::create(['user_id' => 7, 'account_type' => 'user', 'available_balance' => 0]);

    return WithdrawRequest::create(['user_id' => 7, 'account_type' => 'user', 'amount' => $amount, 'bank_number' => 'X', 'status' => 'pending']);
}

// Two admins deciding at once both hold the request as it was read, still "pending".
it('decides a withdraw request once when a second decision comes with a stale copy', function (string $second) {
    $staleCopy = pendingWithdrawal(40);
    $decisions = app(WithdrawRequestService::class);

    expect($decisions->reject($staleCopy, null))->toBeTrue();
    $secondDecided = $second === 'reject' ? $decisions->reject($staleCopy, null) : $decisions->approve($staleCopy);

    expect($secondDecided)->toBeFalse()
        ->and($staleCopy->fresh()->status)->toBe('rejected')
        ->and(Wallet::forAccount('user', 7)->available_balance)->toEqual(40);
})->with(['reject', 'approve']);

it('keeps one wallet per account', function () {
    Wallet::create(['user_id' => 8, 'account_type' => 'user']);

    expect(fn () => Wallet::create(['user_id' => 8, 'account_type' => 'user']))
        ->toThrow(UniqueConstraintViolationException::class);

    // A user and an organization with the same id each have their own wallet.
    expect(Wallet::create(['user_id' => 8, 'account_type' => 'organization'])->exists)->toBeTrue();
});
