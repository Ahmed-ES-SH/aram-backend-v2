<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\StoreWithdrawRequest;
use App\Models\Transaction;
use App\Models\WithdrawRequest;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
     * Admin only. Filter by `status` and `user_id`; 20 per page.
     */
    public function index(Request $request): JsonResponse
    {
        $withdrawRequests = WithdrawRequest::query()
            ->with('user')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('user_id'), fn ($query) => $query->where('user_id', $request->input('user_id')))
            ->latest()
            ->paginate(20);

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
        $wallet = $account->wallet;

        if (! $wallet || $wallet->available_balance < $amount) {
            return response()->json(['message' => 'Insufficient balance'], 422);
        }

        $data = DB::transaction(function () use ($wallet, $request, $account, $amount) {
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

        return $this->successResponse($data, 200, 'Withdrawal request submitted successfully.');
    }

    /**
     * Show one withdraw request.
     *
     * Admin only.
     */
    public function show(WithdrawRequest $withdrawRequest): JsonResponse
    {
        return response()->json($withdrawRequest->load('user'));
    }

    /**
     * Approve a pending withdraw request.
     *
     * Admin only. Marks its transaction completed. Answers 422 when it was already handled.
     */
    public function approve(WithdrawRequest $withdrawRequest): JsonResponse
    {
        if ($withdrawRequest->status !== 'pending') {
            return $this->alreadyProcessed();
        }

        DB::transaction(function () use ($withdrawRequest) {
            $withdrawRequest->update(['status' => 'approved']);
            $this->transactionOf($withdrawRequest)?->update(['status' => 'completed']);
        });

        return response()->json(['message' => 'Withdrawal request approved successfully.']);
    }

    /**
     * Reject a pending withdraw request.
     *
     * Admin only. Returns the amount to the wallet and marks its transaction failed. An
     * optional `note` is saved for the account. Answers 422 when it was already handled.
     */
    public function reject(Request $request, WithdrawRequest $withdrawRequest): JsonResponse
    {
        if ($withdrawRequest->status !== 'pending') {
            return $this->alreadyProcessed();
        }

        DB::transaction(function () use ($withdrawRequest, $request) {
            $withdrawRequest->update([
                'status' => 'rejected',
                'note' => $request->input('note'),
            ]);

            $withdrawRequest->user->wallet->increment('available_balance', $withdrawRequest->amount);
            $this->transactionOf($withdrawRequest)?->update(['status' => 'failed']);
        });

        return response()->json(['message' => 'Withdrawal request rejected and amount returned.']);
    }

    private function transactionOf(WithdrawRequest $withdrawRequest): ?Transaction
    {
        return Transaction::where('source_type', 'withdraw_requests')
            ->where('source_id', $withdrawRequest->id)
            ->first();
    }

    private function alreadyProcessed(): JsonResponse
    {
        return response()->json(['message' => 'This request has already been processed.'], 422);
    }
}
