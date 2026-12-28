<?php

namespace App\Services\Billing;

use App\Models\Transaction;
use App\Models\Wallet;
use App\Models\WithdrawRequest;
use Illuminate\Support\Facades\DB;

/**
 * An admin's decision on a pending withdraw request.
 *
 * Each decision re-reads the request under a row lock and checks it is still pending, so
 * two admins acting at once decide it once: a rejection refunds the wallet only one time.
 */
class WithdrawRequestService
{
    private const PENDING = 'pending';

    /**
     * Returns false, and changes nothing, when the request was already approved or rejected.
     */
    public function approve(WithdrawRequest $withdrawRequest): bool
    {
        return DB::transaction(function () use ($withdrawRequest) {
            $locked = $this->lockedPending($withdrawRequest);

            if ($locked === null) {
                return false;
            }

            $locked->update(['status' => 'approved']);
            $this->transactionOf($locked)?->update(['status' => 'completed']);

            return true;
        });
    }

    /**
     * Returns the amount to the wallet. Returns false, and changes nothing, when the
     * request was already approved or rejected.
     */
    public function reject(WithdrawRequest $withdrawRequest, ?string $note): bool
    {
        return DB::transaction(function () use ($withdrawRequest, $note) {
            $locked = $this->lockedPending($withdrawRequest);

            if ($locked === null) {
                return false;
            }

            $locked->update(['status' => 'rejected', 'note' => $note]);
            Wallet::lockedFor($locked->account_type, (int) $locked->user_id)
                ->increment('available_balance', $locked->amount);
            // The account reads its transactions, not its withdraw requests, so the reason goes there too.
            $this->transactionOf($locked)?->update(array_filter(['status' => 'failed', 'note' => $note]));

            return true;
        });
    }

    private function lockedPending(WithdrawRequest $withdrawRequest): ?WithdrawRequest
    {
        return WithdrawRequest::whereKey($withdrawRequest->getKey())
            ->where('status', self::PENDING)
            ->lockForUpdate()
            ->first();
    }

    private function transactionOf(WithdrawRequest $withdrawRequest): ?Transaction
    {
        return Transaction::where('source_type', 'withdraw_requests')
            ->where('source_id', $withdrawRequest->id)
            ->first();
    }
}
