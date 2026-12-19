<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\AccountQueryRequest;
use App\Http\Requests\Billing\AdjustWalletRequest;
use App\Http\Requests\Billing\LegacyAdjustWalletRequest;
use App\Models\Organization;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Wallet balances. Each account has an available balance it can withdraw and a pending
 * balance that an admin releases into it.
 */
class WalletController extends Controller
{
    use ApiResponse;

    /**
     * Show a wallet.
     *
     * Without `user_id` and `type`, shows the signed-in account's wallet. A wallet is created
     * with zero balances the first time it is read.
     */
    public function show(AccountQueryRequest $request): JsonResponse
    {
        [$type, $accountId] = $request->account();

        $wallet = Wallet::firstOrCreate(
            ['user_id' => $accountId, 'account_type' => $type],
            ['available_balance' => 0, 'pending_balance' => 0],
        );

        $wallet['total_balance'] = $wallet->available_balance + $wallet->pending_balance;

        return $this->successResponse($wallet);
    }

    /**
     * Add money to an account's available balance.
     *
     * Admin only. Records a completed manual deposit.
     */
    public function deposit(AdjustWalletRequest $request, string $type, int $accountId): JsonResponse
    {
        return $this->applyDeposit($this->findAccount($type, $accountId), (float) $request->validated('amount'));
    }

    /**
     * Add money to an account's available balance (old URL).
     *
     * @deprecated Use POST /api/dashboard/wallets/{type}/{accountId}/deposit.
     */
    public function depositLegacy(LegacyAdjustWalletRequest $request): JsonResponse
    {
        return $this->applyDeposit($this->legacyAccount($request), (float) $request->validated('amount'));
    }

    /**
     * Add money to an account's pending balance.
     *
     * Admin only. Records a pending sale.
     */
    public function addPending(AdjustWalletRequest $request, string $type, int $accountId): JsonResponse
    {
        return $this->applyAddPending($this->findAccount($type, $accountId), (float) $request->validated('amount'));
    }

    /**
     * Add money to an account's pending balance (old URL).
     *
     * @deprecated Use POST /api/dashboard/wallets/{type}/{accountId}/pending.
     */
    public function addPendingLegacy(LegacyAdjustWalletRequest $request): JsonResponse
    {
        return $this->applyAddPending($this->legacyAccount($request), (float) $request->validated('amount'));
    }

    /**
     * Move money from an account's pending balance to its available balance.
     *
     * Admin only. Answers 422 when the pending balance is smaller than the amount.
     */
    public function releasePending(AdjustWalletRequest $request, string $type, int $accountId): JsonResponse
    {
        return $this->applyRelease($this->findAccount($type, $accountId), (float) $request->validated('amount'));
    }

    /**
     * Move pending money to the available balance (old URL).
     *
     * @deprecated Use POST /api/dashboard/wallets/{type}/{accountId}/pending/release.
     */
    public function releasePendingLegacy(LegacyAdjustWalletRequest $request): JsonResponse
    {
        return $this->applyRelease($this->legacyAccount($request), (float) $request->validated('amount'));
    }

    private function applyDeposit(User|Organization $account, float $amount): JsonResponse
    {
        DB::transaction(function () use ($account, $amount) {
            $this->walletOf($account)->increment('available_balance', $amount);

            $this->record($account, $amount, 'deposit', 'completed', 'Simulated deposit', ['method' => 'manual']);
        });

        return response()->json(['message' => 'Deposit successful']);
    }

    private function applyAddPending(User|Organization $account, float $amount): JsonResponse
    {
        DB::transaction(function () use ($account, $amount) {
            $this->walletOf($account)->increment('pending_balance', $amount);

            $this->record($account, $amount, 'sale', 'pending', 'Service sale - pending earnings');
        });

        return response()->json(['message' => 'Pending balance added']);
    }

    private function applyRelease(User|Organization $account, float $amount): JsonResponse
    {
        $wallet = $account->wallet;

        if (! $wallet || $wallet->pending_balance < $amount) {
            return response()->json(['message' => 'Not enough pending balance.'], 422);
        }

        DB::transaction(function () use ($account, $wallet, $amount) {
            $wallet->decrement('pending_balance', $amount);
            $wallet->increment('available_balance', $amount);

            $this->record($account, $amount, 'transfer', 'completed', 'Released from pending to available');
        });

        return response()->json(['message' => 'Pending balance released']);
    }

    private function walletOf(User|Organization $account): Wallet
    {
        return $account->wallet ?? $account->wallet()->create([
            'available_balance' => 0,
            'pending_balance' => 0,
        ]);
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

    private function findAccount(string $type, int $accountId): User|Organization
    {
        return $type === 'organization' ? Organization::findOrFail($accountId) : User::findOrFail($accountId);
    }

    private function legacyAccount(LegacyAdjustWalletRequest $request): User|Organization
    {
        return $this->findAccount((string) $request->validated('type'), (int) $request->validated('user_id'));
    }
}
