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
            ->when($filters['query'] ?? null, fn (Builder $q, string $term) => $this->search($q, $term, normalized: true))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->when($benefitType, fn (Builder $q, string $type) => $q->where('benefit_type', $type))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['category_id'] ?? null, fn (Builder $q, string $ids) => $q->whereIn('category_id', explode(',', $ids)))
            ->when(
                ($filters['dateFrom'] ?? null) || ($filters['dateTo'] ?? null),
                fn (Builder $q) => $this->overlapping($q, $filters['dateFrom'] ?? null, $filters['dateTo'] ?? null)
            )
            ->withCount('subCategories')
            ->with('category')
            ->latest()
            ->paginate(12);
    }

    /**
     * Active coupons whose dates include today, with an optional plain-text search.
     */
    public function active(?string $term): Collection
    {
        return Coupon::where('status', 'active')
            ->with('category')
            ->where(fn (Builder $q) => $q->whereNull('start_date')->orWhere('start_date', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()))
            ->when($term, fn (Builder $q, string $term) => $this->search($q, $term, normalized: false))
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
     * Match the code, title or description. Normalized search folds Arabic letter variants.
     */
    private function search(Builder $query, string $term, bool $normalized): void
    {
        $columns = ['code', 'title', 'description'];

        $query->where(function (Builder $q) use ($columns, $term, $normalized) {
            foreach ($columns as $column) {
                $normalized
                    ? $q->orWhereRaw(TextNormalizer::sqlNormalizeColumn($column).' LIKE ?', ['%'.TextNormalizer::normalizeArabic($term).'%'])
                    : $q->orWhere($column, 'LIKE', "%{$term}%");
            }
        });
    }

    /**
     * Coupons whose start or end date falls in the given range.
     */
    private function overlapping(Builder $query, ?string $from, ?string $to): void
    {
        $query->where(function (Builder $q) use ($from, $to) {
            if ($from && $to) {
                $q->whereBetween('start_date', [$from, $to])->orWhereBetween('end_date', [$from, $to]);
            } elseif ($from) {
                $q->where('start_date', '>=', $from)->orWhere('end_date', '>=', $from);
            } else {
                $q->where('start_date', '<=', $to)->orWhere('end_date', '<=', $to);
            }
        });
    }
}
