<?php

namespace App\Services\Marketing;

use App\Models\Coupon;
use App\Models\CouponOrganization;
use App\Models\CouponUsage;
use App\Models\CouponUser;
use App\Models\User;
use Illuminate\Http\Response;

class CouponValidationService
{
    /**
     * Validate the coupon status, dates, and strict usage limits.
     * Use this AFTER the user has been authorized.
     *
     * @param  int|null  $distributingOrgId  The organization ID if this coupon was distributed by one.
     *
     * @throws CouponRefused
     */
    public function validate(Coupon $coupon, ?int $distributingOrgId = null): void
    {
        $now = now();

        // 1. Status Check
        if ($coupon->status !== 'active') {
            throw new CouponRefused(__('coupons.inactive'), Response::HTTP_BAD_REQUEST);
        }

        // 2. Date Checks
        if ($coupon->start_date && $coupon->start_date > $now) {
            throw new CouponRefused(__('coupons.not_started'), Response::HTTP_BAD_REQUEST);
        }

        if (Coupon::notEnded()->whereKey($coupon->id)->doesntExist()) {
            throw new CouponRefused(__('coupons.expired'), Response::HTTP_BAD_REQUEST);
        }

        // 3. Global Usage Limit Check
        // We check the actual recorded usages in coupon_usages table
        if ($coupon->usage_limit) {
            $globalUsageCount = CouponUsage::where('coupon_id', $coupon->id)->count();
            if ($globalUsageCount >= $coupon->usage_limit) {
                throw new CouponRefused(__('coupons.used_up'), Response::HTTP_BAD_REQUEST);
            }
        }

        // 4. Organization Usage Limit Check (Distributed usage)
        // If this coupon comes from an organization (distributed), we must check that organization's specific limit.
        if ($distributingOrgId) {
            $this->checkOrganizationLimit($coupon, $distributingOrgId);
        }
    }

    /**
     * Refuses a user who has used up their own allowance of the coupon. Call it with the
     * coupon row locked, so two requests for the last use can't both pass.
     */
    public function checkUserLimit(Coupon $coupon, User $user): void
    {
        $assignment = CouponUser::where('coupon_id', $coupon->id)->where('user_id', $user->id)->first();

        if ($assignment?->usage_limit !== null && $assignment->current_usage >= $assignment->usage_limit) {
            throw new CouponRefused(__('coupons.used_up_by_you'), Response::HTTP_BAD_REQUEST);
        }
    }

    private function checkOrganizationLimit(Coupon $coupon, int $orgId): void
    {
        $orgRelation = CouponOrganization::where('coupon_id', $coupon->id)
            ->where('organization_id', $orgId)
            ->first();

        // If the *Organization* has a limit for this coupon (not the global limit)
        if ($orgRelation && $orgRelation->usage_limit) {
            // Count total usages attributed to this organization:
            // 1. Usages by the organization itself (user_id is null, org_id is set)
            // 2. Usages by users where organization_id matches (distributed usages)

            $totalOrgUsage = CouponUsage::where('coupon_id', $coupon->id)
                ->where('organization_id', $orgId)
                ->count();

            if ($totalOrgUsage >= $orgRelation->usage_limit) {
                throw new CouponRefused(__('coupons.used_up_by_organization'), Response::HTTP_BAD_REQUEST);
            }
        }
    }
}
