<?php

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Organization;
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

it('shows a coupon only to the accounts it was given to and admins', function () {
    $coupon = guardedCoupon();
    [$holder, $stranger] = User::factory()->count(2)->create();
    [$holdingOrganization, $otherOrganization] = Organization::factory()->count(2)->create();
    $coupon->users()->attach($holder->id);
    $coupon->organizations()->attach($holdingOrganization->id);

    foreach ([$stranger, $otherOrganization] as $account) {
        actingAsAccount($account)->getJson("/api/coupons/{$coupon->id}")->assertForbidden()->assertDontSee('GUARD');
    }
    foreach ([$holder, $holdingOrganization] as $account) {
        actingAsAccount($account)->getJson("/api/coupons/{$coupon->id}")->assertOk()->assertJsonPath('data.code', 'GUARD');
    }
});

it('shows coupon recipients to admins only', function () {
    $coupon = guardedCoupon();
    $holder = User::factory()->create();
    $coupon->users()->attach($holder->id);

    actingAsAccount($holder)->getJson("/api/coupons/{$coupon->id}")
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
