<?php

use App\Mail\NewsletterMail;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CouponOrganization;
use App\Models\CouponUser;
use App\Models\Member;
use App\Models\Newsletter;
use App\Models\Organization;
use App\Models\Promoter;
use App\Models\PromoterRatio;
use App\Models\PromotionActivity;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/*
 * The Marketing routes at their REST paths, and the deprecated aliases that still reach them.
 */

function apiPromoter(string $code = 'REF', string $status = 'active', ?User $account = null): Promoter
{
    $account ??= User::factory()->create();

    return Promoter::create([
        'promoter_type' => 'user', 'promoter_id' => $account->id, 'referral_code' => $code,
        'discount_percentage' => 5, 'status' => $status,
    ]);
}

function apiCoupon(array $attributes = []): Coupon
{
    $category = Category::forceCreate([
        'title_en' => 'Food', 'title_ar' => 'طعام', 'bg_color' => '#ffffff', 'icon_name' => 'food', 'image' => 'food.png',
    ]);

    return Coupon::create($attributes + [
        'title' => 'Coupon', 'description' => 'Text', 'code' => 'C'.uniqid(), 'type' => 'general',
        'benefit_type' => 'fixed', 'discount_value' => 10, 'status' => 'active', 'category_id' => $category->id,
    ]);
}

function apiAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

it('logs a public referral visit once per IP address in two days, with no commission', function () {
    // A visit ratio may still be set in the dashboard; a bare visit is not paid (owner's decision, Dec 23, 2026).
    PromoterRatio::forceCreate(['id' => 1, 'visit_ratio' => 2.5]);
    $promoter = apiPromoter('VISIT');

    $this->postJson('/api/promotion-activities', ['ref_code' => 'VISIT', 'activity_type' => 'visit', 'commission_amount' => 999])
        ->assertCreated()
        ->assertJsonPath('data.promoter_id', $promoter->promoter_id)
        ->assertJsonPath('data.commission_amount', 0);
    expect($promoter->refresh()->total_visits)->toBe(1);

    $this->postJson('/api/promotion-visit', ['ref_code' => 'VISIT', 'activity_type' => 'visit'])
        ->assertForbidden()
        ->assertHeader('Deprecation', 'true');
});

it('refuses referral activity for unknown or disabled codes', function () {
    apiPromoter('OFF', 'disabled');

    $this->postJson('/api/promotion-activities', ['ref_code' => 'NOPE', 'activity_type' => 'visit'])->assertNotFound();
    $this->postJson('/api/promotion-activities', ['ref_code' => 'OFF', 'activity_type' => 'visit'])->assertForbidden();
});

it('shows a promoter profile to its own account only', function () {
    $account = User::factory()->create();
    apiPromoter('SELF', account: $account);

    actingAsAccount($account)->getJson("/api/promoters/{$account->id}?type=user&activities=1")
        ->assertOk()
        ->assertJsonPath('data.promoter.referral_code', 'SELF')
        ->assertJsonPath('data.activities.total', 0);
    actingAsAccount(User::factory()->create())->getJson("/api/promoters/{$account->id}?type=user")->assertForbidden();
});

it('lists the signed-in promoter activities', function () {
    $account = User::factory()->create();
    $promoter = apiPromoter('OWN', account: $account);
    PromotionActivity::create(['promoter_type' => 'user', 'promoter_id' => $promoter->promoter_id, 'activity_type' => 'visit']);

    actingAsAccount($account)->getJson('/api/promoters/me/activities')->assertOk()->assertJsonCount(1, 'data');
    actingAsAccount(User::factory()->create())->getJson('/api/promoters/me/activities')->assertNotFound();
});

it('refuses a disabled referral code', function () {
    apiPromoter('ON');
    apiPromoter('DOWN', 'disabled');

    actingAsAccount(User::factory()->create())->postJson('/api/promoters/check-code', ['ref_code' => 'ON'])->assertOk();
    actingAsAccount(User::factory()->create())->postJson('/api/promoters/check-code', ['ref_code' => 'DOWN'])->assertForbidden();
    actingAsAccount(User::factory()->create())->postJson('/api/promoters/track-visit', ['ref_code' => 'DOWN'])->assertForbidden();
});

it('lets admins manage promoters at the dashboard paths', function () {
    $promoter = apiPromoter('ADMIN');

    apiAdmin()->getJson('/api/dashboard/promoters')->assertOk()->assertJsonCount(1, 'data');
    apiAdmin()->getJson('/api/dashboard/promoters/search?query=admin')->assertOk()->assertJsonCount(1, 'data');
    apiAdmin()->putJson("/api/dashboard/promoters/{$promoter->id}", ['status' => 'disabled'])
        ->assertOk()
        ->assertJsonPath('data.data.status', 'disabled');
    apiAdmin()->deleteJson("/api/dashboard/promoters/{$promoter->id}")->assertOk();

    expect(Promoter::count())->toBe(0);
});

it('lets admins read and change the commission ratios', function () {
    PromoterRatio::forceCreate(['id' => 1]);

    apiAdmin()->putJson('/api/dashboard/promoter-ratios', ['signup_ratio' => 4])->assertOk();
    apiAdmin()->getJson('/api/get-ratios')->assertOk()->assertHeader('Deprecation', 'true')->assertJsonPath('data.signup_ratio', '4.00');
    apiAdmin()->putJson('/api/dashboard/promoter-ratios', ['signup_ratio' => -1])->assertUnprocessable();
});

it('creates, shows, updates and deletes a coupon', function () {
    $category = apiCoupon()->category_id;
    $user = User::factory()->create();

    $id = apiAdmin()->postJson('/api/dashboard/coupons', [
        'code' => 'SAVE10', 'title' => 'Save', 'description' => 'Ten off', 'type' => 'user', 'benefit_type' => 'fixed',
        'discount_value' => 10, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'category_id' => $category,
        'status' => 'active', 'users' => json_encode([['id' => $user->id]]),
    ])->assertCreated()->json('data.id');

    apiAdmin()->getJson("/api/coupons/{$id}")->assertOk()->assertJsonPath('data.users.0.id', $user->id);
    apiAdmin()->putJson("/api/dashboard/coupons/{$id}", ['title' => 'Save more'])->assertOk()->assertJsonPath('data.title', 'Save more');
    apiAdmin()->deleteJson("/api/dashboard/coupons/{$id}")->assertOk();

    expect(Coupon::find($id))->toBeNull()->and(CouponUser::where('coupon_id', $id)->exists())->toBeFalse();
});

it('sends a coupon to accounts and lists it for them', function () {
    $coupon = apiCoupon();
    $user = User::factory()->create();
    $organization = Organization::factory()->create();

    apiAdmin()->postJson('/api/dashboard/coupons/send', [
        'coupon_id' => $coupon->id,
        'users' => json_encode([['id' => $user->id]]),
        'organizations' => [['id' => $organization->id]],
    ])->assertOk();
    apiAdmin()->postJson('/api/dashboard/coupons/send', ['coupon_id' => $coupon->id])->assertUnprocessable();

    actingAsAccount($user)->getJson("/api/coupons/account?type=user&id={$user->id}")->assertOk()->assertJsonCount(1, 'data');
    expect(CouponOrganization::where('organization_id', $organization->id)->exists())->toBeTrue();
});

it('lets only an organization holding a coupon pass it to a user', function () {
    $coupon = apiCoupon();
    $organization = Organization::factory()->create();
    $user = User::factory()->create();
    $body = ['coupon_id' => $coupon->id, 'user_id' => $user->id];

    actingAsAccount($user)->postJson('/api/coupons/distribute', $body)->assertForbidden();
    actingAsAccount($organization)->postJson('/api/coupons/distribute', $body)->assertForbidden();

    CouponOrganization::create(['coupon_id' => $coupon->id, 'organization_id' => $organization->id]);
    actingAsAccount($organization)->postJson('/api/coupons/distribute', $body)->assertOk();

    expect(CouponUser::where('user_id', $user->id)->value('organization_id'))->toBe($organization->id);
});

it('answers 404 for an unknown coupon code', function () {
    actingAsAccount(User::factory()->create())->postJson('/api/coupons/check', ['code' => 'MISSING'])->assertNotFound();
});

it('filters the admin coupon list and lists active coupons', function () {
    apiCoupon(['title' => 'Summer deal']);
    apiCoupon(['title' => 'Winter deal', 'status' => 'inactive']);

    apiAdmin()->getJson('/api/dashboard/coupons?query=summer')->assertOk()->assertJsonCount(1, 'data');
    apiAdmin()->getJson('/api/dashboard/coupons?status=inactive')->assertOk()->assertJsonPath('data.0.title', 'Winter deal');
    apiAdmin()->getJson('/api/dashboard/coupons/active')->assertOk()->assertJsonCount(1, 'data');
});

it('creates, updates and sends a newsletter', function () {
    Mail::fake();
    foreach (['a@example.com', 'b@example.com'] as $email) {
        Member::create(['email' => $email])->forceFill(['confirmed_at' => now()])->save();
    }

    $id = apiAdmin()->postJson('/api/dashboard/newsletters', ['subject' => 'News'])->assertCreated()->json('data.id');
    apiAdmin()->putJson("/api/dashboard/newsletters/{$id}", ['content' => 'Body'])->assertOk()->assertJsonPath('data.content', 'Body');
    apiAdmin()->postJson("/api/dashboard/newsletters/{$id}/send", ['emails' => json_encode(['a@example.com', 'b@example.com'])])->assertOk();
    apiAdmin()->postJson("/api/dashboard/newsletters/{$id}/send", ['emails' => ['not-an-email']])->assertUnprocessable();

    Mail::assertQueued(NewsletterMail::class, 2);
    apiAdmin()->deleteJson("/api/dashboard/newsletters/{$id}")->assertOk();
    expect(Newsletter::count())->toBe(0);
});

it('serves the promoter reports at the dashboard paths', function () {
    $promoter = apiPromoter('REPORT');
    $buyer = User::factory()->create();
    PromotionActivity::create([
        'promoter_type' => 'user', 'promoter_id' => $promoter->promoter_id, 'activity_type' => 'purchase',
        'commission_amount' => 7, 'is_active' => true, 'member_id' => $buyer->id, 'member_type' => 'user',
    ]);
    $query = "promoter_type=user&promoter_id={$promoter->promoter_id}";

    apiAdmin()->getJson("/api/dashboard/promoters/activities-by-type?{$query}&activity_type=purchase")
        ->assertOk()
        ->assertJsonPath('data.0.member.id', $buyer->id);
    apiAdmin()->getJson("/api/dashboard/promoters/top-buyers?{$query}")->assertOk()->assertJsonPath('data.0.member_id', $buyer->id);
    apiAdmin()->getJson('/api/dashboard/promoters/top')->assertOk()->assertJsonPath('data.total', 1);
    apiAdmin()->getJson("/api/promoter-data?account_type=user&account_id={$promoter->promoter_id}")
        ->assertOk()
        ->assertHeader('Deprecation', 'true');
});
