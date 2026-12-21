<?php

namespace App\Services\Marketing;

use App\Models\Promoter;
use App\Models\PromoterRatio;
use App\Models\PromotionActivity;
use App\Models\Referral;
use App\Models\User;

/**
 * Credits a promoter when a new user registers with their referral code.
 */
class ReferralSignupService
{
    /**
     * Records the referral, adds one signup to the promoter and logs a signup activity
     * with the current signup commission. An unknown code is ignored.
     */
    public function record(User $user, string $refCode, ?string $ip, ?string $deviceType): void
    {
        $promoter = Promoter::where('referral_code', $refCode)->first();

        if ($promoter === null) {
            return;
        }

        // Commission ratios live in a single settings row.
        $ratios = PromoterRatio::find(1);

        Referral::create([
            'promoter_id' => $promoter->id,
            'referred_user_id' => $user->id,
            'ip' => $ip,
            'status' => 'converted',
            'converted_at' => now(),
        ]);

        $promoter->increment('total_signups');

        PromotionActivity::create([
            'promoter_type' => $promoter->promoter_type,
            'promoter_id' => $promoter->promoter_id,
            'member_id' => $user->id,
            'member_type' => 'user',
            'activity_type' => 'signup',
            'device_type' => $deviceType,
            'commission_amount' => $ratios->signup_ratio,
            'metadata' => ['user_id' => $user->id, 'account_type' => 'user'],
            'ip_address' => $ip,
            'ref_code' => $refCode,
        ]);
    }
}
