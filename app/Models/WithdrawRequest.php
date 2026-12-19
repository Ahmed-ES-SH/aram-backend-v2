<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'user_id');
    }

    /**
     * Put the account that made the request under the `user` key, whatever its type, so an
     * organization's request never shows the user that shares its id.
     */
    public function useAccountAsUser(): self
    {
        $account = $this->account_type === 'organization' ? $this->organization : $this->user;

        return $this->setRelation('user', $account)->unsetRelation('organization');
    }

    public function transaction()
    {
        return $this->hasOne(Transaction::class, function ($q) {
            $q->where('type', 'withdrawal');
        }, 'id', 'source_id')->where('source_type', 'withdraw_requests');
    }
}
