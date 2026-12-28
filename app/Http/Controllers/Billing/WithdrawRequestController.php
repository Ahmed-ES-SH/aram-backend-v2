<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ListWithdrawRequestsRequest;
use App\Http\Requests\Billing\RejectWithdrawRequest;
use App\Http\Requests\Billing\StoreWithdrawRequest;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Models\WithdrawRequest;
use App\Services\Billing\WithdrawRequestService;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Withdrawals from a wallet's available balance. The amount leaves the balance when the
 * request is made; an admin approves it or rejects it, which returns the amount.
 */
class WithdrawRequestController extends Controller
{
    use ApiResponse;

    /**
     * List withdraw requests, newest first.
     *
     * Admin only. Filter by `status`, and by one account with `user_id` and `account_type`
     * together; 20 per page.
     */
    public function index(ListWithdrawRequestsRequest $request): JsonResponse
    {
        $withdrawRequests = WithdrawRequest::query()
            ->with('account')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('user_id'), fn ($query) => $query->where('user_id', $request->input('user_id')))
            ->when($request->filled('account_type'), fn ($query) => $query->where('account_type', $request->input('account_type')))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $withdrawRequests->getCollection()->each->useAccountAsUser();

        return response()->json($withdrawRequests);
    }

    /**
     * Ask to withdraw money from the signed-in account's wallet.
     *
     * Takes the amount off the available balance at once and records a pending withdrawal.
     * Answers 422 when the available balance is too small.
     */
    public function store(StoreWithdrawRequest $request): JsonResponse
    {
        $account = $request->user();
        $amount = (float) $request->validated('amount');

        $data = DB::transaction(function () use ($request, $account, $amount) {
            $wallet = Wallet::lockedFor((string) AccountAccess::type($account), (int) $account->id);

            if ($wallet->available_balance < $amount) {
                return null;
            }

            $wallet->decrement('available_balance', $amount);

            $withdrawRequest = WithdrawRequest::create([
                'user_id' => $account->id,
                'account_type' => $account->account_type,
                'amount' => $amount,
                'bank_number' => $request->validated('bank_number'),
                'status' => 'pending',
                'meta' => [
                    'method' => $request->validated('method'),
                    'details' => $request->validated('details') ?? [],
                ],
            ]);

            $transaction = Transaction::create([
                'user_id' => $account->id,
                'account_type' => $account->account_type,
                'type' => 'withdrawal',
                'direction' => 'out',
                'amount' => $amount,
                'status' => 'pending',
                'note' => 'Withdrawal request',
                'source_type' => 'withdraw_requests',
                'source_id' => $withdrawRequest->id,
            ]);

            return ['transaction' => $transaction, 'withdrawRequest' => $withdrawRequest];
        });

        if ($data === null) {
            return response()->json(['message' => __('billing.balance_too_small')], 422);
        }

        return $this->successResponse($data, 200, __('billing.withdrawal_requested'));
    }

    /**
     * Show one withdraw request.
     *
     * Admin only.
     */
    public function show(WithdrawRequest $withdrawRequest): JsonResponse
    {
        return response()->json($withdrawRequest->load('account')->useAccountAsUser());
    }

    /**
     * Approve a pending withdraw request.
     *
     * Admin only. Marks its transaction completed. Answers 422 when it was already handled.
     */
    public function approve(WithdrawRequest $withdrawRequest, WithdrawRequestService $decisions): JsonResponse
    {
        if (! $decisions->approve($withdrawRequest)) {
            return $this->alreadyProcessed();
        }

        return response()->json(['message' => __('billing.withdrawal_approved')]);
    }

    /**
     * Reject a pending withdraw request.
     *
     * Admin only. Returns the amount to the wallet and marks its transaction failed. An
     * optional `note` becomes the note of that transaction, where the account reads it. Answers 422 when it was already handled.
     */
    public function reject(RejectWithdrawRequest $request, WithdrawRequest $withdrawRequest, WithdrawRequestService $decisions): JsonResponse
    {
        if (! $decisions->reject($withdrawRequest, $request->validated('note'))) {
            return $this->alreadyProcessed();
        }

        return response()->json(['message' => __('billing.withdrawal_rejected')]);
    }

    private function alreadyProcessed(): JsonResponse
    {
        return response()->json(['message' => __('billing.withdrawal_already_decided')], 422);
    }
}
