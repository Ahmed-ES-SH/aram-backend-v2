<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class WithdrawRequest extends Model
{
    protected $fillable = [
        'user_id',
        'account_type',
        'amount',
        'status',
        'bank_number',
        'note',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    /**
     * The user or organization this belongs to. `account_type` holds the morph alias
     * ('user' or 'organization'), so the id is read as the right kind of account.
     */
    public function account(): MorphTo
    {
        return $this->morphTo('account', 'account_type', 'user_id');
    }

    /**
     * Put the account that made the request under the `user` key, whatever its type, so an
     * organization's request never shows the user that shares its id. Responses have always
     * used the `user` key.
     */
    public function useAccountAsUser(): self
    {
        return $this->setRelation('user', $this->account)->unsetRelation('account');
    }

    public function transaction()
    {
        return $this->hasOne(Transaction::class, function ($q) {
            $q->where('type', 'withdrawal');
        }, 'id', 'source_id')->where('source_type', 'withdraw_requests');
    }
}
