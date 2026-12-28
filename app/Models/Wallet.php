<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Wallet extends Model
{
    use HasFactory;

    /** The most a balance column, decimal(10,2), can hold. */
    public const MAX_BALANCE = 99999999.99;

    protected $fillable = ['user_id', 'account_type', 'available_balance', 'pending_balance'];

    /**
     * The user or organization this belongs to. `account_type` holds the morph alias
     * ('user' or 'organization'), so the id is read as the right kind of account.
     */
    public function account(): MorphTo
    {
        return $this->morphTo('account', 'account_type', 'user_id');
    }

    /**
     * The wallet of one account, created with zero balances if it has none yet.
     */
    public static function forAccount(string $type, int $accountId): self
    {
        return self::firstOrCreate(
            ['user_id' => $accountId, 'account_type' => $type],
            ['available_balance' => 0, 'pending_balance' => 0],
        );
    }

    /**
     * The wallet of one account, locked until the surrounding transaction ends, so two
     * requests cannot both spend the same balance. Call it inside DB::transaction().
     */
    public static function lockedFor(string $type, int $accountId): self
    {
        $wallet = self::forAccount($type, $accountId);

        return self::whereKey($wallet->getKey())->lockForUpdate()->firstOrFail();
    }
}
