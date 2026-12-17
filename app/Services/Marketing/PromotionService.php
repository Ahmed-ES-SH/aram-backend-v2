<?php

namespace App\Services\Marketing;

use App\Models\Organization;
use App\Models\Promoter;
use App\Models\PromotionActivity;
use App\Models\ProvisionalData;
use App\Models\User;
use App\Support\Auth\AccountAccess;

class PromotionService
{
    /**
     * Log a purchase made with a promoter's referral code and link it to the pending payment,
     * so the promoter is credited once the payment is confirmed.
     *
     * @param  array{country?: ?string, device_type?: ?string}  $context
     */
    public function recordPurchase(string $refCode, ProvisionalData $provisionalData, User|Organization|null $member, array $context = []): void
    {
        $promoter = Promoter::where('referral_code', $refCode)->where('status', 'active')->first();

        if (! $promoter || ! $member) {
            return;
        }

        $details = json_decode($provisionalData->metadata, true) ?? [];

        $activity = PromotionActivity::create([
            'promoter_type' => $promoter->promoter_type,
            'promoter_id' => $promoter->promoter_id,
            'metadata' => $details,
            'activity_type' => 'purchase',
            'country' => $context['country'] ?? null,
            'device_type' => $context['device_type'] ?? null,
            'ref_code' => $refCode,
            'member_id' => $member->id,
            'member_type' => AccountAccess::type($member),
        ]);

        $details['activity_id'] = $activity->id;
        $provisionalData->update(['metadata' => json_encode($details)]);
    }
}
