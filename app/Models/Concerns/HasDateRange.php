<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * For models with a `start_date` and an `end_date`.
 */
trait HasDateRange
{
    /**
     * Rows whose dates share at least one day with the given range. A missing date, in the range
     * or in the row, is no limit on that side.
     */
    public function scopeOverlapping(Builder $query, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($from, fn (Builder $q) => $q->where(fn (Builder $end) => $end->whereNull('end_date')->orWhereDate('end_date', '>=', $from)))
            ->when($to, fn (Builder $q) => $q->where(fn (Builder $start) => $start->whereNull('start_date')->orWhereDate('start_date', '<=', $to)));
    }
}
