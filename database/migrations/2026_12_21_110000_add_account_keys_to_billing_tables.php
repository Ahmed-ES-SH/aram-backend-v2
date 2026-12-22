<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One wallet per account, and indexes for the billing lookups that scanned whole tables.
     */
    public function up(): void
    {
        $this->mergeDuplicateWallets();

        Schema::table('wallets', function (Blueprint $table) {
            // Wallet::forAccount creates a wallet on first read; the key makes two first reads
            // at once end with one wallet. It also lets lockForUpdate lock one row.
            $table->unique(['account_type', 'user_id']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            // TransactionController::index: one account's transactions, newest first.
            $table->index(['account_type', 'user_id', 'created_at']);
        });

        Schema::table('withdraw_requests', function (Blueprint $table) {
            // WithdrawRequestController::index filters by user_id.
            $table->index(['user_id', 'account_type']);
        });

        Schema::table('provisional_data', function (Blueprint $table) {
            // Each payment service reads the checkout payload by uniqueId; fulfillment by payment_id.
            $table->index('uniqueId');
            $table->index('payment_id');
        });
    }

    public function down(): void
    {
        Schema::table('provisional_data', function (Blueprint $table) {
            $table->dropIndex(['payment_id']);
            $table->dropIndex(['uniqueId']);
        });

        Schema::table('withdraw_requests', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'account_type']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['account_type', 'user_id', 'created_at']);
        });

        Schema::table('wallets', function (Blueprint $table) {
            $table->dropUnique(['account_type', 'user_id']);
        });
    }

    /**
     * Adds the balances of any extra wallets an account has into its oldest wallet, then
     * deletes the extras, so the unique key can be added without losing money.
     */
    private function mergeDuplicateWallets(): void
    {
        $duplicates = DB::table('wallets')
            ->select('account_type', 'user_id')
            ->groupBy('account_type', 'user_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $account) {
            DB::transaction(function () use ($account) {
                $wallets = DB::table('wallets')
                    ->where('account_type', $account->account_type)
                    ->where('user_id', $account->user_id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $kept = $wallets->first();
                $extraIds = $wallets->skip(1)->pluck('id');

                DB::table('wallets')->where('id', $kept->id)->update([
                    'available_balance' => $wallets->sum('available_balance'),
                    'pending_balance' => $wallets->sum('pending_balance'),
                ]);
                DB::table('wallets')->whereIn('id', $extraIds)->delete();

                Log::warning('Merged duplicate wallets', [
                    'account_type' => $account->account_type,
                    'user_id' => $account->user_id,
                    'kept_wallet_id' => $kept->id,
                    'deleted_wallet_ids' => $extraIds->all(),
                ]);
            });
        }
    }
};
