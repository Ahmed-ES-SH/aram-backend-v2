<?php

namespace App\Services\Marketing;

use App\Models\Organization;
use App\Models\Promoter;
use App\Models\PromotionActivity;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Read-only reports on promoters and the activity they bring in.
 *
 * Activities are keyed by the promoter's account (promoter_type + promoter_id),
 * never by the promoter row id.
 */
class PromoterReportService
{
    private const PER_PAGE = 15;

    /**
     * The promoter profile of an account, or null.
     */
    public function promoterOf(string $type, int $accountId): ?Promoter
    {
        return Promoter::where('promoter_id', $accountId)->where('promoter_type', $type)->first();
    }

    /**
     * An account's activities, newest first.
     */
    public function activities(string $type, int $accountId, ?int $page = null): LengthAwarePaginator
    {
        return PromotionActivity::where('promoter_id', $accountId)
            ->where('promoter_type', $type)
            ->latest()
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);
    }

    /**
     * An account's activities for the admin screen, with the signed-up member on each signup.
     */
    public function activitiesWithSignups(string $type, int $accountId, ?int $page = null): LengthAwarePaginator
    {
        $activities = $this->activities($type, $accountId, $page);

        foreach ($activities->items() as $activity) {
            $activity->member = $activity->activity_type === 'signup'
                ? $this->member($activity->member_type, $activity->member_id)
                : null;
        }

        return $activities;
    }

    /**
     * An account's activities of one type, each with the member it is about.
     */
    public function activitiesOfType(string $type, int $accountId, string $activityType): LengthAwarePaginator
    {
        $activities = PromotionActivity::where('promoter_id', $accountId)
            ->where('promoter_type', $type)
            ->where('activity_type', $activityType)
            ->paginate(self::PER_PAGE);

        $activities->getCollection()->each(function (PromotionActivity $activity) {
            $member = $activity->member_type === 'user'
                ? $activity->userMember()->select('id', 'name', 'email', 'image', 'role')->first()
                : $activity->orgMember()->select('id', 'title as name', 'email', 'logo as image')->first();

            $activity->setRelation('member', $member);
        });

        return $activities;
    }

    /**
     * The five promoters with the highest purchase commissions, each with their own total and trend.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function topPromoters(): Collection
    {
        return PromotionActivity::query()
            ->selectRaw('promoter_id, promoter_type, SUM(commission_amount) as sales')
            ->where('activity_type', 'purchase')
            ->groupBy('promoter_id', 'promoter_type')
            ->orderByDesc('sales')
            ->limit(5)
            ->get()
            ->map(function (PromotionActivity $row) {
                $account = $row->promoter_type === 'organization'
                    ? Organization::select('id', 'title as name', 'logo as image')->find($row->promoter_id)
                    : User::select('id', 'name', 'image')->find($row->promoter_id);

                return [
                    'id' => $row->promoter_id,
                    'name' => $account?->name,
                    'sales' => $row->sales,
                    'avatar' => $account?->image ?? '/defaults/male-noimage.jpg',
                    'trend' => PromotionActivity::where('promoter_id', $row->promoter_id)
                        ->where('promoter_type', $row->promoter_type)
                        ->where('activity_type', 'purchase')
                        ->orderBy('activity_at')
                        ->pluck('commission_amount')
                        ->all(),
                ];
            });
    }

    /**
     * The five members who bought the most through an account's referral link.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function topReferredBuyers(string $type, int $accountId): Collection
    {
        return PromotionActivity::where('promoter_id', $accountId)
            ->where('promoter_type', $type)
            ->where('activity_type', 'purchase')
            ->whereNotNull('member_id')
            ->whereNotNull('member_type')
            ->get()
            ->groupBy(fn (PromotionActivity $item) => $item->member_type.'_'.$item->member_id)
            ->map(function (Collection $items) {
                $first = $items->first();

                return [
                    'member_id' => $first->member_id,
                    'member_type' => $first->member_type,
                    'member' => $this->member($first->member_type, $first->member_id),
                    'purchases' => $items->count(),
                    // The commission earned, which is what the activity stores for a purchase.
                    'total_spent' => $items->sum('commission_amount'),
                    'last_purchase_at' => $items->max('activity_at'),
                ];
            })
            ->sortByDesc('total_spent')
            ->take(5)
            ->values();
    }

    private function member(?string $type, ?int $id): User|Organization|null
    {
        return match ($type) {
            'user' => User::select('id', 'name', 'email', 'image', 'phone')->find($id),
            'organization' => Organization::select('id', 'title as name', 'email', 'logo as image', 'phone_number as phone')->find($id),
            default => null,
        };
    }
}
