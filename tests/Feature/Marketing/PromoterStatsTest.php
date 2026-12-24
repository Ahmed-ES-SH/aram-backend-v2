<?php

use App\Models\Promoter;
use App\Models\PromotionActivity;
use App\Models\User;

/*
 * Promoter activities are keyed by the promoter's account id (promoters.promoter_id),
 * not by the promoter row id. These tests keep the two ids apart on purpose.
 */

function statsPromoter(?User $account = null, string $code = 'CODE'): Promoter
{
    $account ??= User::factory()->create();

    return Promoter::create([
        'promoter_type' => 'user',
        'promoter_id' => $account->id,
        'referral_code' => $code,
        'discount_percentage' => 5,
        'status' => 'active',
    ]);
}

function statsActivity(Promoter $promoter, string $type, float $amount = 0, bool $active = true): PromotionActivity
{
    return PromotionActivity::create([
        'promoter_type' => $promoter->promoter_type,
        'promoter_id' => $promoter->promoter_id,
        'activity_type' => $type,
        'commission_amount' => $amount,
        'is_active' => $active,
        'activity_at' => now(),
    ]);
}

it('shows admins the activities of the promoter they asked for', function () {
    User::factory()->count(3)->create();
    $promoter = statsPromoter(code: 'MINE');
    expect($promoter->id)->not->toBe($promoter->promoter_id);
    statsActivity($promoter, 'visit');
    statsActivity($promoter, 'purchase', 10);

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->getJson("/api/promoter-data?account_type=user&account_id={$promoter->promoter_id}")
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('logs a tracked visit under the promoter account', function () {
    User::factory()->count(3)->create();
    $promoter = statsPromoter(code: 'TRACK');

    actingAsAccount(User::factory()->create())
        ->postJson('/api/promoters/track-visit', ['ref_code' => 'TRACK'])
        ->assertOk();

    expect(PromotionActivity::where('promoter_id', $promoter->promoter_id)->where('activity_type', 'visit')->count())->toBe(1)
        ->and($promoter->fresh()->total_visits)->toBe(1);
});

it('gives each top promoter their own sales total', function () {
    $first = statsPromoter(code: 'FIRST');
    $second = statsPromoter(code: 'SECOND');
    statsActivity($first, 'purchase', 30);
    statsActivity($first, 'purchase', 20);
    statsActivity($second, 'purchase', 5);

    $rows = actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->getJson('/api/top-promoters-data')
        ->assertOk()
        ->json('data.data');

    expect($rows)->toHaveCount(2)
        ->and((float) $rows[0]['sales'])->toBe(50.0)
        ->and($rows[0]['trend'])->toHaveCount(2)
        ->and((float) $rows[1]['sales'])->toBe(5.0)
        ->and($rows[1]['trend'])->toHaveCount(1);
});

it('leaves unpaid purchases and unverified sign-ups out of a promoter\'s totals (MKT-6)', function () {
    $account = User::factory()->create();
    $promoter = statsPromoter($account);
    foreach ([true, false] as $active) {
        statsActivity($promoter, 'purchase', 10, $active);
        statsActivity($promoter, 'signup', 2, $active);
    }

    actingAsAccount($account)->getJson('/api/auth/me')->assertOk();

    expect($promoter->refresh())
        ->total_purchases->toBe(1)
        ->total_earnings->toEqual(12);
});

it('leaves unpaid purchases out of the admin reports (MKT-6)', function () {
    $promoter = statsPromoter();
    $buyer = User::factory()->create();
    foreach ([[10, true], [90, false]] as [$amount, $active]) {
        statsActivity($promoter, 'purchase', $amount, $active)->update(['member_id' => $buyer->id, 'member_type' => 'user']);
    }
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    expect($admin->getJson('/api/dashboard/promoters/top')->assertOk()->json('data.data.0'))
        ->sales->toEqual(10)
        ->trend->toHaveCount(1);
    expect($admin->getJson("/api/dashboard/promoters/top-buyers?promoter_type=user&promoter_id={$promoter->promoter_id}")->json('data.0'))
        ->purchases->toBe(1)
        ->total_commission->toEqual(10);
});
