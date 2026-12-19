<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConversationBlock extends Model
{
    protected $fillable = [
        'conversation_id',
        'blocked_by',
        'blocked_user',
    ];

    public function conversation()
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }
}
