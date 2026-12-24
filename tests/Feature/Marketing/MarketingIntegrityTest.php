<?php

use App\Models\Category;
use App\Models\Coupon;
use App\Models\CouponUser;
use App\Models\Organization;
use App\Models\Promoter;
use App\Models\PromoterRatio;
use App\Models\PromotionActivity;
use App\Models\User;
use App\Services\Auth\EmailVerificationTokenService;
use App\Services\Marketing\CouponUsageService;

/*
 * Promoter keys and coupon limits (Phase 4 of docs/PERFORMANCE_SECURITY_PLAN.md).
 */

function integrityCoupon(array $attributes = []): Coupon
{
    $category = Category::forceCreate([
        'title_en' => 'Food', 'title_ar' => 'طعام', 'bg_color' => '#ffffff', 'icon_name' => 'food', 'image' => 'food.png',
    ]);

    return Coupon::create($attributes + [
        'title' => 'Coupon', 'description' => 'Text', 'code' => 'C'.uniqid(), 'type' => 'general',
        'benefit_type' => 'fixed', 'discount_value' => 10, 'status' => 'active', 'category_id' => $category->id,
    ]);
}

it('lets a user and an organization with the same id both be promoters', function () {
    User::factory()->create(['id' => 600]);
    Organization::factory()->create(['id' => 600]);
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    foreach (['user' => 'U600', 'organization' => 'O600'] as $type => $code) {
        $admin->postJson('/api/dashboard/promoters', [
            'promoter_type' => $type, 'promoter_id' => 600, 'referral_code' => $code,
            'discount_percentage' => '5.0', 'status' => 'active',
        ])->assertCreated();
    }

    expect(Promoter::where('promoter_id', 600)->pluck('promoter_type')->sort()->values()->all())->toBe(['organization', 'user']);
});

it('reports the promoter of the signed-in account type only', function () {
    $user = User::factory()->create(['id' => 601]);
    $organization = Organization::factory()->create(['id' => 601]);
    Promoter::create(['promoter_type' => 'organization', 'promoter_id' => 601, 'referral_code' => 'O601', 'status' => 'active']);

    actingAsAccount($user)->getJson('/api/auth/me')->assertJsonPath('is_promoter', false);
    actingAsAccount($organization)->getJson('/api/auth/me')->assertJsonPath('is_promoter', true);
});

it('shows an organization promoter with the organization\'s own details', function () {
    User::factory()->create(['id' => 602, 'email' => 'someone.else@example.com']);
    $organization = Organization::factory()->create(['id' => 602, 'title' => 'Harbor Clinic']);
    Promoter::create(['promoter_type' => 'organization', 'promoter_id' => 602, 'referral_code' => 'O602']);

    actingAsAccount($organization)->getJson('/api/promoters/602?type=organization')
        ->assertOk()
        ->assertJsonPath('data.promoter.promoter.name', 'Harbor Clinic')
        ->assertJsonPath('data.promoter.promoter.email', $organization->email);
});

it('updates a coupon link when the coupon is sent again instead of adding a second one', function () {
    $coupon = integrityCoupon(['usage_limit' => 3]);
    $user = User::factory()->create();
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));
    $body = ['coupon_id' => $coupon->id, 'users' => [['id' => $user->id]]];

    $admin->postJson('/api/dashboard/coupons/send', $body)->assertOk();
    $admin->postJson('/api/dashboard/coupons/send', $body + ['usage_limit' => 9])->assertOk();

    expect(CouponUser::where('coupon_id', $coupon->id)->where('user_id', $user->id)->sole()->usage_limit)->toBe(9);
});

it('refuses a coupon use past its limit even when applied without the controller\'s checks', function () {
    $coupon = integrityCoupon(['usage_limit' => 1]);
    $usage = app(CouponUsageService::class);

    $usage->apply(User::factory()->create(), $coupon);

    expect(fn () => $usage->apply(User::factory()->create(), $coupon))
        ->toThrow(Exception::class, 'This coupon has reached its usage limit.');
});

// Regression: a referral sign-up stored promoters.id as the activity's promoter, and no member.
it('credits a referral sign-up to the promoter account and activates it when the member verifies', function () {
    PromoterRatio::forceCreate(['id' => 1]);
    $promoterAccount = User::factory()->create(['id' => 700]);
    $promoter = Promoter::create(['promoter_type' => 'user', 'promoter_id' => $promoterAccount->id, 'referral_code' => 'FRIEND']);

    $this->postJson('/api/users', [
        'name' => 'New Member', 'email' => 'referred@example.com', 'password' => 'secret-pass-1',
        'phone' => '0123456789', 'gender' => 'female', 'birth_date' => '1995-04-01', 'ref_code' => 'FRIEND',
    ])->assertCreated();

    $member = User::where('email', 'referred@example.com')->sole();
    $activity = PromotionActivity::where('activity_type', 'signup')->sole();
    expect($activity)->promoter_id->toBe($promoterAccount->id)->member_id->toBe($member->id)->member_type->toBe('user')
        ->and($promoter->id)->not->toBe($promoterAccount->id);

    $token = app(EmailVerificationTokenService::class)->issue($member);
    $this->get("/api/email-verification/{$member->id}?token={$token}&account_type=user")->assertRedirect();

    expect($activity->fresh()->is_active)->toBeTruthy();
});
