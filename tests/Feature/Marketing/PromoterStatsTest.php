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

function statsActivity(Promoter $promoter, string $type, float $amount = 0): PromotionActivity
{
    return PromotionActivity::create([
        'promoter_type' => $promoter->promoter_type,
        'promoter_id' => $promoter->promoter_id,
        'activity_type' => $type,
        'commission_amount' => $amount,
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
