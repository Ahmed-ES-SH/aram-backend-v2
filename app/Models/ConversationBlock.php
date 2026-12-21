<?php

namespace App\Models;

use App\Support\Auth\AccountAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One side of a conversation blocking the other. Both sides are an account type and id.
 */
class ConversationBlock extends Model
{
    protected $fillable = [
        'conversation_id',
        'blocker_type',
        'blocker_id',
        'blocked_type',
        'blocked_id',
    ];

    public function conversation()
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    public function scopeBlockedBy(Builder $query, Model $account): Builder
    {
        return $query->where('blocker_type', AccountAccess::type($account))->where('blocker_id', $account->getKey());
    }
}
