<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Appointment extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'organization_id',
        'start_time',
        'end_time',
        'price',
        'is_paid',
        'status',
        'user_notes',
        'organization_notes',
        'confirmed_at',
        'rejected_at',
        'cancelled_at',
    ];

    /**
     * Rows that hold their time: pending or confirmed bookings, and the times an organization
     * blocked, which blockTimes stores as cancelled_by_org rows with no user.
     */
    public function scopeHoldingTheirTime(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereIn('status', ['pending', 'confirmed'])
            ->orWhere(fn (Builder $q) => $q->where('status', 'cancelled_by_org')->whereNull('user_id')));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }
}
