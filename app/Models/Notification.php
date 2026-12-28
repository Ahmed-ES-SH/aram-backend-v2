<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $fillable = [
        'content',
        'is_read',
        'sender_type',
        'recipient_type',
        'sender_id',
        'recipient_id',
    ];

    // The column's default, so the answer to a create has it too.
    protected $attributes = ['is_read' => false];

    protected $casts = [
        'sender_id' => 'integer',
        'recipient_id' => 'integer',
        'is_read' => 'boolean',
    ];

    public function sender()
    {
        return $this->morphTo();
    }

    public function recipient()
    {
        return $this->morphTo();
    }
}
