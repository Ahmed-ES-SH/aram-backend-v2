<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class PromotionActivity extends Model
{
    protected $fillable = [
        'promoter_type',
        'promoter_id',
        'activity_type',
        'metadata',
        'ip_address',
        'country',
        'device_type',
        'ref_code',
        'commission_amount',
        'activity_at',
        'is_active',
        'member_id',
        'member_type',
    ];

    protected $casts = [
        'metadata' => 'array',
        'activity_at' => 'datetime',
    ];

    /**
     * Purchases whose payment arrived. A purchase is logged at checkout and becomes active once it is paid.
     */
    public function scopePaidPurchases(Builder $query): Builder
    {
        return $query->where('activity_type', 'purchase')->where('is_active', true);
    }

    /**
     * The user or organization credited with this activity.
     */
    public function promoter(): MorphTo
    {
        return $this->morphTo('promoter', 'promoter_type', 'promoter_id');
    }

    public function userMember()
    {

        return $this->belongsTo(User::class, 'member_id');
    }

    public function orgMember()
    {

        return $this->belongsTo(Organization::class, 'member_id');
    }
}
