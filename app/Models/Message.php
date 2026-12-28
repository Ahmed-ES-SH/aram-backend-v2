<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    /** In characters. In emoji it still fits the `message` column and one Reverb event (config/reverb.php). */
    public const MAX_LENGTH = 5000;

    protected $fillable = [
        'message',
        'message_type',
        'attachment',
        'conversation_id',
        'sender_id',
        'sender_type',
        'receiver_id',
        'receiver_type',
        'is_read',
    ];

    // The column's default, so the answer to a create has it too.
    protected $attributes = ['is_read' => false];

    // Multipart requests send ids as text; every answer and live event has them as numbers.
    protected $casts = [
        'conversation_id' => 'integer',
        'sender_id' => 'integer',
        'receiver_id' => 'integer',
        'is_read' => 'boolean',
    ];

    public function conversation()
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    public function sender()
    {
        return $this->morphTo();
    }

    public function receiver()
    {
        return $this->morphTo();
    }
}
