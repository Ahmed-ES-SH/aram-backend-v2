<?php

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Promoter;
use App\Models\PromotionActivity;
use App\Models\User;

/*
 * Who can read an account's coupons and a coupon's recipients, and what the public
 * referral endpoint may record.
 */

function guardedCoupon(): Coupon
{
    $category = Category::forceCreate([
        'title_en' => 'Gifts', 'title_ar' => 'هدايا', 'bg_color' => '#ffffff', 'icon_name' => 'gift', 'image' => 'gift.png',
    ]);

    return Coupon::create([
        'title' => 'Coupon', 'description' => 'Text', 'code' => 'GUARD', 'type' => 'user', 'benefit_type' => 'fixed',
        'discount_value' => 5, 'status' => 'active', 'category_id' => $category->id,
    ]);
}

it('lets an account list only its own coupons', function () {
    $owner = User::factory()->create();
    guardedCoupon()->users()->attach($owner->id);

    actingAsAccount(User::factory()->create())->getJson("/api/coupons/account?type=user&id={$owner->id}")->assertForbidden();
    actingAsAccount($owner)->getJson("/api/coupons/account?type=user&id={$owner->id}")->assertOk();
});

it('shows coupon recipients to admins only', function () {
    $coupon = guardedCoupon();
    $coupon->users()->attach(User::factory()->create()->id);

    actingAsAccount(User::factory()->create())->getJson("/api/coupons/{$coupon->id}")
        ->assertOk()
        ->assertJsonMissingPath('data.users');
    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson("/api/coupons/{$coupon->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data.users');
});

it('records only visits from the public referral endpoint', function () {
    $account = User::factory()->create();
    Promoter::create([
        'promoter_type' => 'user', 'promoter_id' => $account->id, 'referral_code' => 'PUBLIC',
        'discount_percentage' => 5, 'status' => 'active',
    ]);

    $this->postJson('/api/promotion-activities', ['ref_code' => 'PUBLIC', 'activity_type' => 'purchase'])->assertUnprocessable();
    $this->postJson('/api/promotion-activities', ['ref_code' => 'PUBLIC', 'activity_type' => 'visit', 'member_id' => 99, 'member_type' => 'user'])
        ->assertCreated();

    expect(PromotionActivity::count())->toBe(1)
        ->and(PromotionActivity::first()->member_id)->toBeNull();
});
