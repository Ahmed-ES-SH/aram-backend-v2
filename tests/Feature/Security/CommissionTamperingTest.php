<?php

use App\Models\PromotionActivity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A promoter with an ordinary visit activity, paid at the visit ratio.
 */
function promoterVisit(): PromotionActivity
{
    DB::table('promoter_ratios')->insert(['id' => 1, 'visit_ratio' => 0.5, 'signup_ratio' => 1, 'purchase_ratio' => 9, 'created_at' => now(), 'updated_at' => now()]);
    $promoter = User::factory()->create();
    DB::table('promoters')->insert(['promoter_id' => $promoter->id, 'promoter_type' => 'user', 'referral_code' => 'PROMO1', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

    return PromotionActivity::create([
        'promoter_id' => $promoter->id, 'promoter_type' => 'user', 'activity_type' => 'visit',
        'commission_amount' => 0.5, 'ip_address' => '1.1.1.1', 'is_active' => true,
    ]);
}

it('SVC-1: a service order cannot change a promoter activity', function () {
    $activity = promoterVisit();

    actingAsAccount(User::factory()->create())->postJson('/api/service-orders', [
        'service_id' => servicePage()->id,
        'activity_id' => $activity->id,
        'metadata' => json_encode(['slug' => 'logo-design', 'metadata' => [], 'country' => 'Mars', 'ip_address' => '6.6.6.6']),
    ])->assertCreated();

    expect($activity->fresh())
        ->commission_amount->toEqual(0.5)
        ->ip_address->toBe('1.1.1.1')
        ->is_active->toBeTruthy();
});

it('creates a service order without files', function () {
    actingAsAccount(User::factory()->create())->postJson('/api/service-orders', [
        'service_id' => servicePage()->id,
        'metadata' => json_encode(['slug' => 'logo-design', 'metadata' => []]),
    ])->assertCreated();
});

describe('MKT-1 and MKT-3: counting visits', function () {
    it('counts one visit for a whole IPv6 /64 network', function () {
        promoterVisit();

        foreach (['2001:db8:1:2::1', '2001:db8:1:2:ffff::9'] as $address) {
            $this->withServerVariables(['REMOTE_ADDR' => $address])
                ->postJson('/api/promotion-activities', ['ref_code' => 'PROMO1', 'activity_type' => 'visit']);
        }

        expect(PromotionActivity::where('ip_address', '2001:db8:1:2::/64')->count())->toBe(1);
    });

    it('rate limits the public visit route per visitor', function () {
        promoterVisit();

        foreach (range(1, 10) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
                ->postJson('/api/promotion-activities', ['ref_code' => 'PROMO1', 'activity_type' => 'visit']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->postJson('/api/promotion-activities', ['ref_code' => 'PROMO1', 'activity_type' => 'visit'])
            ->assertTooManyRequests();
    });

    it('counts a signed-in visit once in two days', function () {
        promoterVisit();
        $visitor = User::factory()->create();

        foreach (range(1, 3) as $i) {
            actingAsAccount($visitor)->postJson('/api/promoters/track-visit', ['ref_code' => 'PROMO1'])->assertOk();
        }

        expect(DB::table('promoters')->where('referral_code', 'PROMO1')->value('total_visits'))->toBe(1);
    });
});
