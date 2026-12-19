<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Wallet extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'account_type', 'available_balance', 'pending_balance'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'user_id');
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
