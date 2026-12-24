<?php

namespace App\Services\Marketing;

use App\Models\Coupon;
use App\Models\CouponCategory;
use App\Models\CouponOrganization;
use App\Models\CouponUser;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes coupons and hands them out to accounts.
 */
class CouponService
{
    /**
     * Create a coupon with its sub-categories and the accounts that may use it.
     *
     * @param  array<string, mixed>  $data  validated StoreCouponRequest data
     */
    public function create(array $data): Coupon
    {
        return DB::transaction(function () use ($data) {
            $coupon = Coupon::create(collect($data)->except(['image', 'sub_categories', 'users', 'organizations'])->all());

            foreach ($data['sub_categories'] ?? [] as $subCategoryId) {
                CouponCategory::firstOrCreate(['subcategory_id' => $subCategoryId, 'coupon_id' => $coupon->id]);
            }

            foreach ($data['organizations'] ?? [] as $organization) {
                CouponOrganization::firstOrCreate(['organization_id' => $organization['id'], 'coupon_id' => $coupon->id]);
            }

            foreach ($data['users'] ?? [] as $user) {
                CouponUser::firstOrCreate(['user_id' => $user['id'], 'coupon_id' => $coupon->id]);
            }

            return $coupon;
        });
    }

    /**
     * Update a coupon. A given sub_categories list replaces the current one.
     *
     * @param  array<string, mixed>  $data  validated UpdateCouponRequest data
     */
    public function update(Coupon $coupon, array $data): Coupon
    {
        DB::transaction(function () use ($coupon, $data) {
            $coupon->update(collect($data)->except(['image', 'sub_categories'])->all());

            if (! empty($data['sub_categories'])) {
                CouponCategory::where('coupon_id', $coupon->id)->delete();

                foreach ($data['sub_categories'] as $subCategoryId) {
                    CouponCategory::firstOrCreate(['coupon_id' => $coupon->id, 'subcategory_id' => $subCategoryId]);
                }
            }
        });

        return $coupon->fresh(['subCategories']);
    }

    /**
     * Delete a coupon and its links to accounts and sub-categories.
     */
    public function delete(Coupon $coupon): void
    {
        DB::transaction(function () use ($coupon) {
            $coupon->users()->detach();
            $coupon->organizations()->detach();
            $coupon->subCategories()->detach();
            $coupon->delete();
        });
    }

    /**
     * Give a coupon to users and organizations, resetting their usage.
     *
     * @param  array<string, mixed>  $data  validated SendCouponRequest data
     *
     * @throws ValidationException when no account is given
     */
    public function send(array $data): void
    {
        $coupon = Coupon::findOrFail($data['coupon_id']);
        $users = $data['users'] ?? [];
        $organizations = $data['organizations'] ?? [];
        $limit = $data['usage_limit'] ?? $coupon->usage_limit;

        if (empty($users) && empty($organizations)) {
            throw ValidationException::withMessages([
                'targets' => 'At least one user or organization must be selected.',
            ]);
        }

        DB::transaction(function () use ($users, $organizations, $coupon, $limit) {
            $rows = fn (array $accounts, string $key) => collect($accounts)
                ->map(fn ($account) => [
                    $key => $account['id'],
                    'coupon_id' => $coupon->id,
                    'current_usage' => 0,
                    'usage_limit' => $limit,
                ])
                ->values()
                ->all();

            if (! empty($users)) {
                CouponUser::upsert($rows($users, 'user_id'), ['user_id', 'coupon_id'], ['usage_limit', 'current_usage']);
            }

            if (! empty($organizations)) {
                CouponOrganization::upsert($rows($organizations, 'organization_id'), ['organization_id', 'coupon_id'], ['usage_limit', 'current_usage']);
            }
        });
    }

    public function isGivenTo(User|Organization $account, Coupon $coupon): bool
    {
        return $account instanceof Organization
            ? $this->organizationHolds($account, $coupon->id)
            : CouponUser::where('coupon_id', $coupon->id)->where('user_id', $account->id)->exists();
    }

    /**
     * Whether the organization was given this coupon and may pass it on.
     */
    public function organizationHolds(Organization $organization, int $couponId): bool
    {
        return CouponOrganization::where('coupon_id', $couponId)
            ->where('organization_id', $organization->id)
            ->exists();
    }

    /**
     * Pass a coupon from an organization to one of its users, resetting the user's usage.
     *
     * @param  array<string, mixed>  $data  validated DistributeCouponRequest data
     */
    public function distribute(Organization $organization, array $data): void
    {
        $coupon = Coupon::findOrFail($data['coupon_id']);

        CouponUser::updateOrCreate(
            ['user_id' => $data['user_id'], 'coupon_id' => $coupon->id],
            [
                'organization_id' => $organization->id,
                'current_usage' => 0,
                'usage_limit' => $data['usage_limit'] ?? $coupon->usage_limit,
            ]
        );
    }
}
