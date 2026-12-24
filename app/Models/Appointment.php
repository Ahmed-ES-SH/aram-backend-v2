<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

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

    /** A booking without an end time lasts this long. */
    public const DEFAULT_MINUTES = 30;

    /** A booking that is still to happen: it holds its time and can be cancelled. */
    public const OPEN_STATUSES = ['pending', 'confirmed'];

    protected function casts(): array
    {
        return [
            // Clock times in Oman, so they go out without a zone.
            'start_time' => 'datetime:Y-m-d H:i:s',
            'end_time' => 'datetime:Y-m-d H:i:s',
            'is_paid' => 'boolean',
            'confirmed_at' => 'datetime',
            'rejected_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function endsAt(): Carbon
    {
        return $this->end_time ?? $this->start_time->copy()->addMinutes(self::DEFAULT_MINUTES);
    }

    /**
     * Rows that hold their time: pending or confirmed bookings, and the times an organization
     * blocked, which blockTimes stores as cancelled_by_org rows with no user.
     */
    public function scopeHoldingTheirTime(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereIn('status', self::OPEN_STATUSES)
            ->orWhere(fn (Builder $q) => $q->where('status', 'cancelled_by_org')->whereNull('user_id')));
    }

    /**
     * Appointments that end after the given clock time in Oman. Older rows may lack an end time.
     */
    public function scopeEndingAfter(Builder $query, CarbonInterface $time): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('end_time', '>', $time)
            ->orWhere(fn (Builder $q) => $q->whereNull('end_time')
                ->where('start_time', '>', $time->copy()->subMinutes(self::DEFAULT_MINUTES))));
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
