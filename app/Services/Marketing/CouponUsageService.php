<?php

namespace App\Services\Marketing;

use App\Models\Card;
use App\Models\Coupon;
use App\Models\CouponOrganization;
use App\Models\CouponUsage;
use App\Models\CouponUser;
use App\Models\Organization;
use App\Models\User;
use App\Services\Cards\OwnedCardIssuer;
use App\Support\Auth\AccountAccess;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;

class CouponUsageService
{
    public function __construct(
        private readonly CouponValidationService $validation,
        private readonly OwnedCardIssuer $cardIssuer,
    ) {}

    /**
     * Apply the coupon benefit and record usage.
     * This method handles the Transaction. It checks the coupon's limits itself, with the
     * coupon row locked, so two requests for the last free use cannot both get it.
     *
     * @param  array  $data  Additional data needed for usage (e.g. card_id)
     * @return array Result data
     *
     * @throws Exception
     */
    public function apply(User|Organization $account, Coupon $coupon, ?int $distributingOrgId = null, array $data = []): array
    {
        return DB::transaction(function () use ($account, $coupon, $distributingOrgId, $data) {
            $coupon = Coupon::whereKey($coupon->getKey())->lockForUpdate()->firstOrFail();
            $this->validation->validate($coupon, $distributingOrgId);

            // An organization's own limit is checked by validate(), through $distributingOrgId.
            if ($account instanceof User) {
                $this->validation->checkUserLimit($coupon, $account);
            }

            // Handle specific benefit types
            if ($coupon->benefit_type === 'free_card') {
                $this->applyFreeCardBenefit($account, $coupon, $data);
            }

            // Record the usage securely
            $this->recordUsage($account, $coupon, $distributingOrgId);

            return ['status' => 'success', 'message' => __('coupons.applied')];
        });
    }

    /**
     * For an organization using its own coupon, $distributingOrgId is the organization itself.
     */
    private function recordUsage(User|Organization $account, Coupon $coupon, ?int $distributingOrgId): void
    {
        $userId = $account instanceof User ? $account->id : null;

        // 1. Create CouponUsage Record
        CouponUsage::create([
            'coupon_id' => $coupon->id,
            'user_id' => $userId,
            'organization_id' => $distributingOrgId, // Tracks who distributed it (or null if general/direct)
            'discount_applied' => 0, // Default to 0 for free_card, or calculation logic for others
        ]);

        // 2. Increment User Counter
        // We only care if there is a specific assignment record to increment
        if ($userId !== null) {
            CouponUser::where('user_id', $userId)
                ->where('coupon_id', $coupon->id)
                ->increment('current_usage');
        }

        // 3. Increment Organization Counter (Critical for distributed limits)
        if ($distributingOrgId) {
            CouponOrganization::where('organization_id', $distributingOrgId)
                ->where('coupon_id', $coupon->id)
                ->increment('current_usage');
        }
    }

    private function applyFreeCardBenefit(User|Organization $account, Coupon $coupon, array $data): void
    {
        $cardId = $data['card_id'] ?? null;
        if (! $cardId) {
            throw new Exception(__('coupons.card_required'), 400);
        }

        // Coupons and cards have separate categories, so any card on sale may be chosen.
        $card = Card::onPublicSite()->find($cardId) ?? throw new Exception(__('coupons.card_unavailable'), 400);

        // Calculate Duration
        $durationRaw = $card->duration ?? null;
        $months = 12; // Default
        if ($durationRaw && preg_match('/(\d+)/', $durationRaw, $matches)) {
            $months = intval($matches[1]);
        }

        $issueDate = Carbon::now();
        $expiryDate = (clone $issueDate)->addMonths($months);

        $this->cardIssuer->issue([
            'owner_id' => $account->id,
            'owner_type' => AccountAccess::type($account),
            'issue_date' => $issueDate,
            'usage_limit' => $coupon->usage_limit, // Or should this be checking card logic? Using coupon limit as requested in old code logic.
            'expiry_date' => $expiryDate,
            'current_usage' => 0,
            'status' => 'active',
            'card_id' => $cardId,
        ]);
    }
}
