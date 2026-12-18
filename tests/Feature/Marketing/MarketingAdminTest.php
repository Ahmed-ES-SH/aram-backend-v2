<?php

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Organization;
use App\Models\Promoter;
use App\Models\User;

/*
 * Admin screens of the Marketing domain: promoters and coupons.
 */

function marketingCoupon(array $attributes = []): Coupon
{
    $category = Category::forceCreate([
        'title_en' => 'Health', 'title_ar' => 'صحة', 'bg_color' => '#ffffff', 'icon_name' => 'health', 'image' => 'health.png',
    ]);

    return Coupon::create($attributes + [
        'title' => 'Coupon', 'description' => 'Text', 'code' => 'C'.uniqid(), 'type' => 'general',
        'benefit_type' => 'percentage', 'discount_value' => 10, 'status' => 'active', 'category_id' => $category->id,
    ]);
}

function marketingAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

it('adds an organization as a promoter', function () {
    $organization = Organization::factory()->create();

    marketingAdmin()->postJson('/api/add-promoter', [
        'promoter_type' => 'organization',
        'promoter_id' => $organization->id,
        'referral_code' => 'ORGCODE',
        'discount_percentage' => '5.0',
        'status' => 'active',
    ])->assertCreated();

    expect(Promoter::where('promoter_type', 'organization')->where('promoter_id', $organization->id)->exists())->toBeTrue();
});

it('filters the admin coupon list by benefit type', function () {
    marketingCoupon(['benefit_type' => 'percentage']);
    marketingCoupon(['benefit_type' => 'fixed']);

    marketingAdmin()->getJson('/api/dashboard/coupons?benefit_type=fixed')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.benefit_type', 'fixed');
});

it('finds promoters by account name or referral code', function () {
    $account = User::factory()->create(['name' => 'Mona Promoter']);
    Promoter::create(['promoter_type' => 'user', 'promoter_id' => $account->id, 'referral_code' => 'FINDME', 'discount_percentage' => 5, 'status' => 'active']);

    marketingAdmin()->postJson('/api/search-for-promoter', ['query' => 'mona'])->assertOk()->assertJsonCount(1, 'data');
    marketingAdmin()->postJson('/api/search-for-promoter', ['query' => 'findme'])->assertOk()->assertJsonCount(1, 'data');
});

it('keeps a coupon code that is sent back unchanged on update', function () {
    $coupon = marketingCoupon(['code' => 'KEEP']);
    $other = marketingCoupon(['code' => 'TAKEN']);

    marketingAdmin()->putJson("/api/dashboard/coupons/{$coupon->id}", ['code' => 'KEEP', 'title' => 'Renamed'])->assertOk();
    marketingAdmin()->putJson("/api/dashboard/coupons/{$coupon->id}", ['code' => $other->code])->assertUnprocessable();
});
