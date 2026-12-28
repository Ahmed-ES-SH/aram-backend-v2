<?php

namespace App\Services\Marketing;

use App\Models\Organization;
use App\Models\Promoter;
use App\Models\PromoterRatio;
use App\Models\PromotionActivity;
use App\Models\ProvisionalData;
use App\Models\User;
use App\Support\Auth\AccountAccess;
use Illuminate\Support\Facades\DB;

class PromotionService
{
    public function __construct(private PromoterStatsService $stats) {}

    /**
     * Log a purchase made with a promoter's referral code and link it to the pending payment,
     * so the promoter is credited once the payment is confirmed.
     *
     * @param  array{country?: ?string, device_type?: ?string}  $context
     */
    public function recordPurchase(string $refCode, ProvisionalData $provisionalData, User|Organization|null $member, array $context = []): void
    {
        $promoter = Promoter::where('referral_code', $refCode)->where('status', 'active')->first();

        if (! $promoter || ! $member || $promoter->isAccount($member)) {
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

    /**
     * Pay the promoter the purchase commission for an activity that recordPurchase() logged.
     * Call it once the payment is confirmed.
     */
    public function creditPurchase(int $activityId): void
    {
        $activity = PromotionActivity::find($activityId);

        if ($activity === null) {
            return;
        }

        $activity->update([
            'is_active' => true,
            'commission_amount' => PromoterRatio::current()->purchase_ratio,
            'activity_at' => now(),
        ]);
        $this->stats->refreshAfterCommit($activity);
    }

    /**
     * The promoter that owns a referral code, or null.
     */
    public function promoterByCode(?string $refCode): ?Promoter
    {
        return $refCode ? Promoter::where('referral_code', $refCode)->first() : null;
    }

    /**
     * Whether this IP address already visited through the promoter's link in the last two days.
     */
    public function visitedRecently(Promoter $promoter, string $ip): bool
    {
        return PromotionActivity::where('ip_address', $ip)
            ->where('promoter_id', $promoter->promoter_id)
            ->where('promoter_type', $promoter->promoter_type)
            ->where('activity_at', '>', now()->subDays(2))
            ->exists();
    }

    /**
     * Count a visit reported by the public tracking pixel and log it. A visit alone earns no
     * commission: promoters are paid for sign-ups and purchases.
     *
     * @param  array<string, mixed>  $data  validated StorePromoterActivity data
     */
    public function recordVisit(Promoter $promoter, array $data, string $ip): PromotionActivity
    {
        $data['metadata'] = [
            'ip_address' => $ip,
            // Stored values shown in the Arabic dashboard: "unknown country" and "unknown".
            'country' => $data['country'] ?? 'بلد غير محدد',
            'device_type' => $data['device_type'] ?? 'غير محدد',
            'ref_code' => $data['ref_code'] ?? null,
            'activity_type' => $data['activity_type'],
            'browser' => $data['browser'] ?? null,
        ];

        return DB::transaction(function () use ($promoter, $data, $ip) {
            $promoter->increment('total_visits');

            return PromotionActivity::create([
                'promoter_id' => $promoter->promoter_id,
                'promoter_type' => $promoter->promoter_type,
                'ip_address' => $ip,
                'commission_amount' => 0,
                'is_active' => true,
                'activity_at' => now(),
            ] + $data);
        });
    }

    /**
     * Count a visit through a referral link and log it as an activity.
     */
    public function trackVisit(Promoter $promoter, string $ip, ?string $referer, ?string $userAgent): void
    {
        DB::transaction(function () use ($promoter, $ip, $referer, $userAgent) {
            $promoter->increment('total_visits');

            PromotionActivity::create([
                'promoter_type' => $promoter->promoter_type,
                'promoter_id' => $promoter->promoter_id,
                'activity_type' => 'visit',
                'activity_at' => now(),
                'metadata' => ['url' => $referer, 'user_agent' => $userAgent],
                'ip_address' => $ip,
                'device_type' => $this->deviceType($userAgent),
                'ref_code' => $promoter->referral_code,
            ]);
        });
    }

    private function deviceType(?string $userAgent): string
    {
        return match (true) {
            empty($userAgent) => 'unknown',
            (bool) preg_match('/(tablet|ipad|playbook)|(android(?!.*(mobi|opera mini)))/i', $userAgent) => 'tablet',
            (bool) preg_match('/(up.browser|up.link|mmp|symbian|smartphone|midp|wap|phone|android|iemobile)/i', $userAgent) => 'mobile',
            default => 'desktop',
        };
    }
}
