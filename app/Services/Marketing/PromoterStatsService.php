<?php

namespace App\Services\Marketing;

use App\Models\Promoter;
use App\Models\PromotionActivity;

/**
 * Keeps a promoter's stored totals in step with their promotion activity log.
 */
class PromoterStatsService
{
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
