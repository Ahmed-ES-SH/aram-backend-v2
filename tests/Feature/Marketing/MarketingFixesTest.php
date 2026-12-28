<?php

use App\Models\Card;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\CouponUser;
use App\Models\Newsletter;
use App\Models\Organization;
use App\Models\OwnedCard;
use App\Models\Promoter;
use App\Models\PromoterRatio;
use App\Models\PromotionActivity;
use App\Models\User;
use App\Services\Marketing\ReferralSignupService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/*
 * Regression tests for the Marketing bugs in docs/INTEGRATION_BUGS_PLAN.md.
 */

function fixPromoter(User|Organization $account, string $code, array $attributes = []): Promoter
{
    return Promoter::create($attributes + [
        'promoter_type' => $account instanceof User ? 'user' : 'organization', 'promoter_id' => $account->id,
        'referral_code' => $code, 'discount_percentage' => 5, 'status' => 'active',
    ]);
}

function fixCoupon(array $attributes = []): Coupon
{
    $category = Category::forceCreate([
        'title_en' => 'Food', 'title_ar' => 'طعام', 'bg_color' => '#ffffff', 'icon_name' => 'food', 'image' => 'food.png',
    ]);

    return Coupon::create($attributes + [
        'title' => 'Coupon', 'description' => 'Text', 'code' => 'C'.uniqid(), 'type' => 'user', 'benefit_type' => 'fixed',
        'discount_value' => 10, 'status' => 'active', 'category_id' => $category->id,
        'start_date' => '2026-01-01', 'end_date' => '2030-12-31',
    ]);
}

function fixCard(bool $active): Card
{
    $categoryId = DB::table('card_categories')->insertGetId([
        'title_en' => 'Gold', 'title_ar' => 'ذهبي', 'bg_color' => '#000', 'icon_name' => 'star', 'image' => 'x.png', 'is_active' => true,
    ]);

    return Card::forceCreate([
        'title' => 'Gold card', 'description' => 'd', 'price_before_discount' => 20, 'price' => 20,
        'duration' => '12 months', 'image' => 'x.png', 'active' => $active, 'category_id' => $categoryId,
    ]);
}

function fixAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

it('refuses a referral code that another promoter has (MKT-3)', function () {
    fixPromoter(User::factory()->create(), 'TAKEN');
    $mine = fixPromoter(User::factory()->create(), 'MINE');

    fixAdmin()->postJson('/api/dashboard/promoters', [
        'promoter_type' => 'user', 'promoter_id' => User::factory()->create()->id, 'referral_code' => 'TAKEN',
        'discount_percentage' => 5, 'status' => 'active',
    ])->assertStatus(422);
    fixAdmin()->putJson("/api/dashboard/promoters/{$mine->id}", ['referral_code' => 'TAKEN'])->assertStatus(422);
    fixAdmin()->putJson("/api/dashboard/promoters/{$mine->id}", ['referral_code' => 'MINE'])->assertOk();
});

it('takes a discount between 0 and 100 only (MKT-7)', function (mixed $discount, int $status) {
    fixAdmin()->postJson('/api/dashboard/promoters', [
        'promoter_type' => 'user', 'promoter_id' => User::factory()->create()->id, 'referral_code' => 'NEW',
        'discount_percentage' => $discount, 'status' => 'active',
    ])->assertStatus($status);
})->with([
    'whole number' => [5, 201],
    'all of it' => [100, 201],
    'more than the price' => [100.5, 422],
    'negative' => [-1, 422],
]);

it('credits a sign-up to an active promoter only (MKT-5)', function (string $status, int $signups) {
    PromoterRatio::forceCreate(['id' => 1, 'signup_ratio' => 2]);
    $promoter = fixPromoter(User::factory()->create(), 'FRIEND', ['status' => $status]);

    foreach ([User::factory()->create(), Organization::factory()->create()] as $member) {
        app(ReferralSignupService::class)->record($member, 'FRIEND', '1.1.1.1', null);
    }

    expect($promoter->refresh()->total_signups)->toBe($signups)
        ->and(PromotionActivity::pluck('member_type')->all())->toBe($signups ? ['user', 'organization'] : []);
})->with([
    'active' => ['active', 2],
    'disabled' => ['disabled', 0],
]);

it('gives a free card only when that card is on sale (MKT-8, CARD-8)', function (bool $active, int $status, int $cards) {
    $coupon = fixCoupon(['benefit_type' => 'free_card']);
    $user = User::factory()->create();
    CouponUser::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'current_usage' => 0]);

    actingAsAccount($user)->postJson('/api/coupons/check', ['code' => $coupon->code, 'card_id' => fixCard($active)->id])
        ->assertStatus($status);

    expect(OwnedCard::count())->toBe($cards)->and(CouponUser::sole()->current_usage)->toBe($cards);
})->with([
    'on sale' => [true, 201, 1],
    'switched off' => [false, 400, 0],
]);

it('shows only the code and its discount when a code is checked (MKT-9)', function () {
    fixPromoter(User::factory()->create(), 'CHECK', ['total_earnings' => 900]);

    $data = actingAsAccount(User::factory()->create())->postJson('/api/promoters/check-code', ['ref_code' => 'CHECK'])
        ->assertOk()->json('data');

    expect($data)->toEqual(['referral_code' => 'CHECK', 'discount_percentage' => '5.00']);
});

it('lists organization promoters and admins too (MKT-11)', function () {
    fixPromoter(Organization::factory()->create(), 'ORG');
    fixPromoter(User::factory()->create(['role' => 'admin']), 'ADMIN');

    fixAdmin()->getJson('/api/dashboard/promoters')->assertOk()->assertJsonCount(2, 'data');
});

it('refuses a coupon in the language of the request (MKT-12)', function () {
    $coupon = fixCoupon();

    actingAsAccount(User::factory()->create())
        ->postJson('/api/coupons/check', ['code' => $coupon->code], ['Accept-Language' => 'ar'])
        ->assertForbidden()
        ->assertJsonPath('message', 'غير مصرح لك باستخدام هذا الكوبون');
});

it('deletes a newsletter\'s images with it (MKT-12)', function () {
    fixAdmin()->post('/api/dashboard/newsletters', ['subject' => 'News', 'section_2_image' => UploadedFile::fake()->image('a.jpg')])
        ->assertCreated();
    $newsletter = Newsletter::sole();
    $file = public_path('images/newsletters/'.basename($newsletter->section_2_image));
    expect($file)->toBeFile();

    fixAdmin()->deleteJson("/api/dashboard/newsletters/{$newsletter->id}")->assertOk();

    expect(file_exists($file))->toBeFalse();
});

it('lets one coupon date change alone, checked against the saved one (MKT-13)', function (array $body, int $status) {
    fixAdmin()->putJson('/api/dashboard/coupons/'.fixCoupon()->id, $body)->assertStatus($status);
})->with([
    'later start' => [['start_date' => '2026-06-01'], 200],
    'start after the saved end' => [['start_date' => '2031-01-01'], 422],
    'end before the saved start' => [['end_date' => '2025-01-01'], 422],
    'no category' => [['category_id' => null], 422],
]);

it('hides who bought and what they wrote from the promoter, not from admins (MKT-101)', function (string $uri, string $path) {
    $account = User::factory()->create();
    fixPromoter($account, 'FRIEND', ['status' => 'active']);
    PromotionActivity::create([
        'promoter_id' => $account->id, 'promoter_type' => 'user', 'activity_type' => 'purchase', 'ref_code' => 'FRIEND', 'ip_address' => '203.0.113.9',
        'member_id' => $account->id, 'member_type' => 'user', 'metadata' => ['data_type' => 'book', 'total_invoice' => 7, 'items' => ['notes' => 'private note']],
    ]);

    $own = actingAsAccount($account)->getJson(str_replace('{id}', (string) $account->id, $uri))->assertOk();

    expect(array_keys($own->json($path)))->toBe([
        'id', 'activity_type', 'ref_code', 'country', 'device_type', 'commission_amount', 'is_active', 'activity_at', 'created_at', 'data_type', 'total_invoice',
    ])->and($own->json($path.'.data_type'))->toBe('book');

    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson("/api/promoters/{$account->id}?type=user&activities=1")
        ->assertJsonPath('data.activities.data.0.metadata.items.notes', 'private note');
})->with([
    'own list' => ['/api/promoters/me/activities', 'data.0'],
    'old URL of the own list' => ['/api/promoter-activities', 'data.0'],
    'profile' => ['/api/promoters/{id}?type=user&activities=1', 'data.activities.data.0'],
]);

it('says why a coupon is refused', function (array $coupon, bool $given, int $status, string $message) {
    $user = User::factory()->create();
    $coupon = fixCoupon($coupon);
    if ($given) {
        CouponUser::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'current_usage' => 1, 'usage_limit' => 1]);
    }

    actingAsAccount($user)->postJson('/api/coupons/check', ['code' => $coupon->code])
        ->assertStatus($status)->assertExactJson(['message' => $message]);
})->with([
    'not given' => [[], false, 403, 'You are not allowed to use this coupon.'],
    'inactive' => [['status' => 'inactive'], true, 400, 'This coupon is not active.'],
    'not started' => [['start_date' => '2030-01-01'], true, 400, 'This coupon is not valid yet.'],
    'expired' => [['end_date' => '2026-01-02'], true, 400, 'This coupon has expired.'],
    'used up by the user' => [[], true, 400, 'You have used this coupon as many times as you may.'],
    'for organizations' => [['type' => 'organization'], true, 403, 'You are not allowed to use this coupon.'],
]);

it('does not show a database error at the coupon check (MKT-104)', function () {
    config(['app.debug' => false]);
    $user = User::factory()->create();
    $coupon = fixCoupon();
    CouponUser::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'current_usage' => 0]);
    CouponUsage::creating(fn () => DB::select('select * from missing_table'));

    actingAsAccount($user)->postJson('/api/coupons/check', ['code' => $coupon->code])->assertStatus(500)->assertExactJson(['message' => 'Server Error']);
});

it('explains a refused coupon in the language of the request (MKT-204)', function (string $language, string $text) {
    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson('/api/dashboard/coupons', [], ['Accept-Language' => $language])
        ->assertJsonValidationErrors(['code' => $text]);
})->with([
    'English, as before' => ['en', 'Coupon code is required.'],
    'Arabic' => ['ar', 'رمز الكوبون مطلوب.'],
]);
