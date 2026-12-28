<?php

namespace App\Services\Billing;

use App\Models\Organization;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Support\Auth\AccountAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin changes to a wallet's balances. Each change locks the wallet row and records a
 * transaction in the same database transaction, so the balance and its history agree.
 */
class WalletService
{
    public function deposit(User|Organization $account, float $amount): void
    {
        DB::transaction(function () use ($account, $amount) {
            $this->add($this->lockedWalletOf($account), 'available_balance', $amount);
            $this->record($account, $amount, 'deposit', 'completed', 'Simulated deposit', ['method' => 'manual']);
        });
    }

    public function addPending(User|Organization $account, float $amount): void
    {
        DB::transaction(function () use ($account, $amount) {
            $this->add($this->lockedWalletOf($account), 'pending_balance', $amount);
            $this->record($account, $amount, 'sale', 'pending', 'Service sale - pending earnings');
        });
    }

    /**
     * Moves money from the pending balance to the available balance. Returns false, and
     * changes nothing, when the pending balance is smaller than the amount.
     */
    public function releasePending(User|Organization $account, float $amount): bool
    {
        return DB::transaction(function () use ($account, $amount) {
            $wallet = $this->lockedWalletOf($account);

            if ($wallet->pending_balance < $amount) {
                return false;
            }

            $wallet->decrement('pending_balance', $amount);
            $this->add($wallet, 'available_balance', $amount);
            $this->record($account, $amount, 'transfer', 'completed', 'Released from pending to available');

            return true;
        });
    }

    /**
     * @throws ValidationException when the balance would pass what its column can hold
     */
    private function add(Wallet $wallet, string $balance, float $amount): void
    {
        if ($wallet->{$balance} + $amount > Wallet::MAX_BALANCE) {
            throw ValidationException::withMessages(['amount' => __('billing.balance_too_large')]);
        }

        $wallet->increment($balance, $amount);
    }

    private function lockedWalletOf(User|Organization $account): Wallet
    {
        return Wallet::lockedFor((string) AccountAccess::type($account), (int) $account->id);
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function record(User|Organization $account, float $amount, string $type, string $status, string $note, ?array $meta = null): void
    {
        Transaction::create([
            'user_id' => $account->id,
            'account_type' => $account->account_type,
            'type' => $type,
            'direction' => 'in',
            'amount' => $amount,
            'status' => $status,
            'note' => $note,
            'meta' => $meta,
        ]);
    }
}
