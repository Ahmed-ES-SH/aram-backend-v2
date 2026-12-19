<?php

namespace App\Models\Concerns;

use App\Support\Auth\AccountAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * For models with an `is_active` flag: admins see every row, everyone else only active ones.
 */
trait HasActiveFlag
{
    public function scopeVisibleTo(Builder $query, mixed $account): Builder
    {
        return AccountAccess::isAdmin($account) ? $query : $query->where('is_active', true);
    }
}
