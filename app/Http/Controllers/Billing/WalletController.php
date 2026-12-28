<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\AccountQueryRequest;
use App\Http\Requests\Billing\AdjustWalletRequest;
use App\Http\Requests\Billing\LegacyAdjustWalletRequest;
use App\Models\Organization;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Billing\WalletService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Wallet balances. Each account has an available balance it can withdraw and a pending
 * balance that an admin releases into it.
 */
class WalletController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly WalletService $wallets) {}

    /**
     * Show a wallet.
     *
     * Without `user_id` and `type`, shows the signed-in account's wallet. A wallet is created
     * with zero balances the first time it is read. Answers 404 when the named account does not exist.
     */
    public function show(AccountQueryRequest $request): JsonResponse
    {
        [$type, $accountId] = $request->account();

        $this->findAccount($type, $accountId);
        $wallet = Wallet::forAccount($type, $accountId);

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
        $this->wallets->deposit($account, $amount);

        return response()->json(['message' => __('billing.deposit_done')]);
    }

    private function applyAddPending(User|Organization $account, float $amount): JsonResponse
    {
        $this->wallets->addPending($account, $amount);

        return response()->json(['message' => __('billing.pending_added')]);
    }

    private function applyRelease(User|Organization $account, float $amount): JsonResponse
    {
        return $this->wallets->releasePending($account, $amount)
            ? response()->json(['message' => __('billing.pending_released')])
            : response()->json(['message' => __('billing.pending_too_small')], 422);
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
