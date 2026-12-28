<?php

namespace App\Services\Marketing;

use App\Models\Coupon;
use App\Support\Helpers\TextNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reads coupons for the admin screens and for accounts.
 */
class CouponFetchService
{
    /**
     * The admin coupon list, newest first, with optional search and filters.
     *
     * @param  array<string, mixed>  $filters  validated ListCouponsRequest data
     */
    public function paginateForAdmin(array $filters): LengthAwarePaginator
    {
        $benefitType = $filters['benefit_type'] ?? $filters['benefitType'] ?? null;

        return Coupon::query()
            ->when($filters['query'] ?? null, fn (Builder $q, string $term) => $this->search($q, $term))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->when($benefitType, fn (Builder $q, string $type) => $q->where('benefit_type', $type))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['category_id'] ?? null, fn (Builder $q, string $ids) => $q->whereIn('category_id', explode(',', $ids)))
            ->overlapping($filters['dateFrom'] ?? null, $filters['dateTo'] ?? null)
            ->withCount('subCategories')
            ->with('category')
            ->latest()
            ->paginate(12);
    }

    /**
     * Active coupons whose dates include today, with an optional search.
     */
    public function active(?string $term): Collection
    {
        return Coupon::where('status', 'active')
            ->with('category')
            ->where(fn (Builder $q) => $q->whereNull('start_date')->orWhere('start_date', '<=', now()))
            ->notEnded()
            ->when($term, fn (Builder $q, string $term) => $this->search($q, $term))
            ->get();
    }

    /**
     * Active coupons given to one account, with how many times that account used each.
     */
    public function forAccount(string $type, int $id): Collection
    {
        [$relation, $table, $usageColumn] = $type === 'organization'
            ? ['organizations', 'organizations', 'organization_id']
            : ['users', 'users', 'user_id'];

        return Coupon::withCount(['usages as usage_count' => fn (Builder $q) => $q->where($usageColumn, $id)])
            ->where('status', 'active')
            ->whereHas($relation, fn (Builder $q) => $q->where("{$table}.id", $id))
            ->get();
    }

    /**
     * Match the code, title or description.
     */
    private function search(Builder $query, string $term): Builder
    {
        return TextNormalizer::whereContains($query, ['code', 'title', 'description'], $term);
    }
}
