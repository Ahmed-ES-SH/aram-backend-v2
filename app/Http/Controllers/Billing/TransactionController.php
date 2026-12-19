<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\AccountQueryRequest;
use App\Models\Transaction;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

class TransactionController extends Controller
{
    use ApiResponse;

    /**
     * List wallet transactions, newest first.
     *
     * Without `user_id` and `type`, lists the signed-in account's transactions. 15 per page;
     * answers 404 when there are none.
     */
    public function index(AccountQueryRequest $request): JsonResponse
    {
        [$type, $accountId] = $request->account();

        $transactions = Transaction::where('user_id', $accountId)
            ->where('account_type', $type)
            ->latest()
            ->paginate(15);

        if ($transactions->total() === 0) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($transactions);
    }
}
