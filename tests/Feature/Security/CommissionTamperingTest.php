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
