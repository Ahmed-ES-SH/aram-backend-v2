<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'account_type',
        'type',
        'direction',
        'amount',
        'status',
        'source_type',
        'source_id',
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
}
