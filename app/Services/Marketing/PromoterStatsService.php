<?php

namespace App\Services\Marketing;

use App\Models\Promoter;
use App\Models\PromotionActivity;
use Illuminate\Support\Facades\DB;

/**
 * Keeps a promoter's stored totals in step with their promotion activity log.
 */
class PromoterStatsService
{
    /**
     * Recounts the totals of the promoter behind an activity that has just become active. It runs
     * after the caller's transaction, and a failure is only reported: the payment or sign-up that
     * led here must go through, and the promoter's next sign-in recounts them again.
     */
    public function refreshAfterCommit(PromotionActivity $activity): void
    {
        DB::afterCommit(fn () => rescue(function () use ($activity) {
            $promoter = Promoter::where('promoter_id', $activity->promoter_id)->where('promoter_type', $activity->promoter_type)->first();

            if ($promoter !== null) {
                $this->refresh($promoter, $activity->promoter_type);
            }
        }));
    }

    /**
     * Recounts signups, purchases and earnings from the activity log and saves them
     * on the promoter, in one query. An activity is active once the member verified their
     * email or the purchase was paid; only active ones earn, and only paid purchases count.
     */
    public function refresh(Promoter $promoter, string $promoterType): void
    {
        $totals = PromotionActivity::where('promoter_id', $promoter->promoter_id)
            ->where('promoter_type', $promoterType)
            ->selectRaw("COALESCE(SUM(activity_type = 'signup'), 0) AS signups")
            ->selectRaw("COALESCE(SUM(activity_type = 'purchase' AND is_active), 0) AS purchases")
            ->selectRaw('COALESCE(SUM(IF(is_active, commission_amount, 0)), 0) AS earnings')
            ->first();

        $promoter->update([
            'total_signups' => (int) $totals->signups,
            'total_purchases' => (int) $totals->purchases,
            'total_earnings' => $totals->earnings,
        ]);
    }
}
