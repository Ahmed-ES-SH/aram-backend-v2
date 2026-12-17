<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StripeEvent extends Model
{
    protected $fillable = ['event_id', 'type'];

    /**
     * Record the event and say whether this is the first time it was seen.
     */
    public static function recordFirstDelivery(string $eventId, string $type): bool
    {
        return static::insertOrIgnore([
            'event_id' => $eventId,
            'type' => $type,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }
}
