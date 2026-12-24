<?php

namespace App\Services\Marketing;

use App\Models\Organization;
use App\Models\Promoter;
use App\Models\PromoterRatio;
use App\Models\PromotionActivity;
use App\Models\Referral;
use App\Models\User;
use App\Support\Auth\AccountAccess;

/**
 * Credits a promoter when a new user or organization registers with their referral code.
 */
class ReferralSignupService
{
    /**
     * Records the referral, adds one signup to the promoter and logs a signup activity
     * with the current signup commission. An unknown or disabled code is ignored.
     */
    public function record(User|Organization $member, string $refCode, ?string $ip, ?string $deviceType): void
    {
        $promoter = Promoter::where('referral_code', $refCode)->where('status', 'active')->first();

        if ($promoter === null) {
            return;
        }

        $memberType = AccountAccess::type($member);
        // Commission ratios live in a single settings row.
        $ratios = PromoterRatio::find(1);

        // The referrals table can only point at a user.
        if ($member instanceof User) {
            Referral::create([
                'promoter_id' => $promoter->id,
                'referred_user_id' => $member->id,
                'ip' => $ip,
                'status' => 'converted',
                'converted_at' => now(),
            ]);
        }

        $promoter->increment('total_signups');

        PromotionActivity::create([
            'promoter_type' => $promoter->promoter_type,
            'promoter_id' => $promoter->promoter_id,
            'member_id' => $member->id,
            'member_type' => $memberType,
            'activity_type' => 'signup',
            'device_type' => $deviceType,
            'commission_amount' => $ratios->signup_ratio,
            'metadata' => ['user_id' => $member->id, 'account_type' => $memberType],
            'ip_address' => $ip,
            'ref_code' => $refCode,
        ]);
    }
}
