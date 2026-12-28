<?php

use App\Models\Appointment;
use App\Models\Coupon;
use App\Models\CouponUser;
use App\Models\Offer;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/*
 * Dates, opening hours and sign-up offers. Regression tests for group 5 of docs/BUG_FIX_PLAN_2.md.
 * Oman is four hours ahead of UTC, the zone the server and these clocks use.
 */

function signUpWithOffer(array $offer = [], array $organization = []): Illuminate\Testing\TestResponse
{
    Mail::fake();
    $categoryId = DB::table('categories')->insertGetId(['title_en' => 'Dental', 'title_ar' => 'أسنان', 'bg_color' => '#fff', 'icon_name' => 'tooth', 'image' => 'x.png']);
    $subCategoryId = DB::table('sub_categories')->insertGetId(['title_en' => 'Braces', 'title_ar' => 'تقويم', 'bg_color' => '#fff', 'icon_name' => 'tooth', 'image' => 'x.png', 'parent_id' => $categoryId]);

    return test()->post('/api/organizations/sign-up', [
        'email' => 'clinic@example.com', 'password' => 'password-1', 'title' => 'Clinic', 'description' => 'Teeth', 'phone_number' => '24123456',
        'open_at' => '09:00', 'close_at' => '17:00', 'confirmation_price' => 5, 'confirmation_status' => 1, 'booking_status' => 1,
        'image' => UploadedFile::fake()->image('a.jpg'), 'logo' => UploadedFile::fake()->image('b.jpg'),
        'categories' => [$categoryId], 'subcategories' => [$subCategoryId],
        'offer' => $offer + [
            'title' => 'Ten off', 'description' => 'All', 'discount_type' => 'percentage', 'discount_value' => 10, 'code' => 'TEN',
            'start_date' => '2027-01-01', 'end_date' => '2027-02-01', 'category_id' => $categoryId, 'categories' => [$categoryId],
            'image' => UploadedFile::fake()->image('c.jpg'),
        ],
        ...$organization,
    ], ['Accept' => 'application/json']);
}

it('takes only the checked fields of a sign-up offer (ORG-101)', function () {
    signUpWithOffer(['status' => 'expired', 'usage_limit' => 9, 'number_of_uses' => 3])->assertSuccessful();

    expect(Offer::sole()->only(['title', 'status', 'usage_limit', 'number_of_uses']))
        ->toBe(['title' => 'Ten off', 'status' => 'active', 'usage_limit' => null, 'number_of_uses' => 0])
        ->and(Offer::sole()->categories()->count())->toBe(1);
});

it('answers 422, not 500, for a sign-up its columns cannot hold (ORG-104, ORG-108)', function (array $offer, array $organization, string $field) {
    signUpWithOffer($offer, $organization)->assertUnprocessable()->assertJsonValidationErrorFor($field);

    expect(Organization::count())->toBe(0);
})->with([
    'offer title' => [['title' => str_repeat('a', 256)], [], 'offer.title'],
    'discount' => [['discount_value' => 100000000], [], 'offer.discount_value'],
    'keyword' => [[], ['keywords' => [999]], 'keywords.0'],
]);

it('takes no booking for an unpublished organization, free or paid (ORG-102)', function (string $status) {
    $organization = Organization::factory()->create(['status' => $status]);
    $organization->forceFill(['confirmation_price' => 7])->save();
    $time = now()->addDay()->format('Y-m-d').' 10:00';
    $user = actingAsAccount(User::factory()->create());

    $user->postJson("/api/organizations/{$organization->id}/appointments", ['start_time' => $time])->assertUnprocessable();
    $user->postJson('/api/payment/create-session', ['data_type' => 'book', 'organization_id' => $organization->id, 'start_time' => $time])->assertUnprocessable();

    expect(Appointment::count())->toBe(0);
})->with(['not_published', 'under_review']);

it('shows an offer to the public from its first to its last day in Oman (ORG-105, ORG-202)', function (string $utcNow, int $listed) {
    $this->travelTo($utcNow);
    $organization = Organization::factory()->create();
    offerFor($organization, ['start_date' => '2026-12-30', 'end_date' => '2026-12-31']);

    $this->getJson('/api/offers')->assertJsonCount($listed, 'data');
    actingAsAccount($organization)->getJson("/api/organizations/{$organization->id}/offers/all")->assertOk();
})->with([
    '23:59 the day before' => ['2026-12-29 19:59:00', 0],
    '00:00 on the first day' => ['2026-12-29 20:00:00', 1],
    '23:59 on the last day' => ['2026-12-31 19:59:00', 1],
    '00:00 the day after' => ['2026-12-31 20:00:00', 0],
]);

it('lets an offer start today in Oman, not yesterday (ORG-202)', function (string $start, bool $accepted) {
    // 01:00 on 30 December in Oman.
    $this->travelTo('2026-12-29 21:00:00');
    $organization = Organization::factory()->create();

    $errors = actingAsAccount($organization)
        ->postJson('/api/offers', ['organization_id' => $organization->id, 'start_date' => $start, 'end_date' => '2027-01-30'])
        ->assertUnprocessable()->json('errors');

    expect(array_key_exists('start_date', $errors))->toBe(! $accepted);
})->with([['2026-12-30', true], ['2026-12-29', false]]);

it('compares opening hours as times (ORG-103)', function (array $filter, int $found) {
    Organization::factory()->create(['open_at' => '09:00', 'close_at' => '17:00']);

    $this->getJson('/api/organizations?'.http_build_query($filter))->assertStatus($found ? 200 : 404);
})->with([
    'at opening time' => [['time' => '09:00:00'], 1],
    'at closing time' => [['time' => '17:00:00'], 1],
    'a second after closing' => [['time' => '17:00:01'], 0],
    'range that is just the hours' => [['open_time' => '09:00:00', 'close_time' => '17:00:00'], 1],
    'range that opens later' => [['open_time' => '09:00:01', 'close_time' => '17:00:00'], 0],
]);

it('saves opening hours as hours and minutes, and keeps an old value sent back (ORG-103)', function (string $saved, string $sent, int $status, string $kept) {
    $organization = Organization::factory()->create(['open_at' => $saved]);

    actingAsAccount($organization)->putJson("/api/organizations/{$organization->id}", ['open_at' => $sent])->assertStatus($status);

    expect($organization->refresh()->open_at)->toBe($kept);
})->with([
    'with seconds' => ['09:00', '10:30:00', 200, '10:30'],
    'not a time' => ['09:00', '9 AM', 422, '09:00'],
    'an old value' => ['9 AM', '9 AM', 200, '9 AM'],
]);

it('changes nothing on an organization when a keyword is unknown (ORG-104)', function (array $keywords, int $status) {
    DB::table('keywords')->insert(['id' => 5, 'title' => 'braces']);
    $organization = Organization::factory()->create(['title' => 'Old']);

    actingAsAccount($organization)->putJson("/api/organizations/{$organization->id}", ['title' => 'New', 'keywords' => $keywords])->assertStatus($status);

    expect($organization->refresh()->title)->toBe($status === 200 ? 'New' : 'Old')
        ->and($organization->keywords()->pluck('keywords.id')->all())->toBe($status === 200 ? [5] : []);
})->with([
    'an id' => [[5], 200],
    'an object' => [[['id' => 5, 'title' => 'braces']], 200],
    'an unknown id' => [[5, 6], 422],
    'an unknown object' => [[['id' => 6]], 422],
]);

it('keeps the old picture when the rest of the update fails (ORG-104)', function () {
    $file = public_path('images/organizations/old_'.uniqid().'.jpg');
    Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($file));
    file_put_contents($file, 'x');
    $organization = Organization::factory()->create(['title' => 'Old', 'image' => url('images/organizations/'.basename($file))]);
    App\Models\OrganizationBenefit::creating(fn () => throw new RuntimeException('The database went away.'));

    actingAsAccount($organization)->post("/api/organizations/{$organization->id}", [
        '_method' => 'PUT', 'title' => 'New', 'image' => UploadedFile::fake()->image('new.jpg'), 'benefits' => [['title' => 'Parking']],
    ], ['Accept' => 'application/json'])->assertStatus(500);

    expect($organization->refresh()->title)->toBe('Old')->and(file_exists($file))->toBeTrue();
    unlink($file);
});

it('blocks times that are still ahead and refuses ones it cannot read (ORG-203)', function (array $items, int $status, array $blocked) {
    // 10:00 in Oman.
    $this->travelTo('2026-12-28 06:00:00');
    $organization = Organization::factory()->create();

    actingAsAccount($organization)->postJson("/api/organizations/{$organization->id}/blocked-times", ['appointments' => $items])->assertStatus($status);

    expect(Appointment::pluck('start_time')->map->format('H:i')->all())->toBe($blocked);
})->with([
    'a day already begun' => [[
        ['start_time' => '2026-12-28 09:00', 'end_time' => '2026-12-28 10:00'],
        ['start_time' => '2026-12-28 09:30', 'end_time' => '2026-12-28 10:30'],
        ['start_time' => '2026-12-28T11:00', 'end_time' => '2026-12-28T12:00'],
        ['start_time' => '2026-12-28 13:00'],
    ], 200, ['09:30', '11:00']],
    'only past times' => [[['start_time' => '2026-12-27 09:00', 'end_time' => '2026-12-27 10:00']], 409, []],
    'not a date' => [[['start_time' => 'soon', 'end_time' => '2026-12-28 12:00']], 422, []],
    'ends before it starts' => [[['start_time' => '2026-12-28 12:00', 'end_time' => '2026-12-28 11:00']], 422, []],
]);

it('lets a coupon run to the end of its last day in Oman (MKT-102)', function (string $end, string $utcNow, bool $usable) {
    $user = User::factory()->create();
    $categoryId = DB::table('categories')->insertGetId(['title_en' => 'Food', 'title_ar' => 'طعام', 'bg_color' => '#fff', 'icon_name' => 'food', 'image' => 'x.png']);
    $coupon = Coupon::create([
        'title' => 'Coupon', 'description' => 'Text', 'code' => 'LAST', 'type' => 'user', 'benefit_type' => 'fixed', 'discount_value' => 1,
        'status' => 'active', 'category_id' => $categoryId, 'start_date' => '2027-01-01', 'end_date' => $end,
    ]);
    CouponUser::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'current_usage' => 0]);
    $this->travelTo($utcNow);

    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson('/api/dashboard/coupons/active')->assertOk()->assertJsonCount($usable ? 1 : 0, 'data');
    actingAsAccount($user)->postJson('/api/coupons/check', ['code' => 'LAST'])->assertStatus($usable ? 200 : 400);
})->with([
    'a date alone, 23:59 on it' => ['2027-02-28', '2027-02-28 19:59:59', true],
    'a date alone, 00:00 the day after' => ['2027-02-28', '2027-02-28 20:00:00', false],
    'a time, on it' => ['2027-02-28 10:00:00', '2027-02-28 10:00:00', true],
    'a time, after it' => ['2027-02-28 10:00:00', '2027-02-28 10:00:01', false],
]);

it('saves a coupon date with a zone as UTC (MKT-103)', function (string $sent, string $saved) {
    $categoryId = DB::table('categories')->insertGetId(['title_en' => 'Food', 'title_ar' => 'طعام', 'bg_color' => '#fff', 'icon_name' => 'food', 'image' => 'x.png']);

    actingAsAccount(User::factory()->create(['role' => 'admin']))->postJson('/api/dashboard/coupons', [
        'title' => 'C', 'description' => 'D', 'code' => 'Z', 'type' => 'user', 'benefit_type' => 'fixed', 'discount_value' => 1, 'status' => 'active',
        'category_id' => $categoryId, 'start_date' => '2027-01-01', 'end_date' => $sent,
    ])->assertCreated();

    expect(DB::table('coupons')->value('end_date'))->toBe($saved);
})->with([
    'from a browser' => ['2027-02-28T19:59:59.000Z', '2027-02-28 19:59:59'],
    'with an offset' => ['2027-02-28T23:59:59+04:00', '2027-02-28 19:59:59'],
    'a date alone' => ['2027-02-28', '2027-02-28 00:00:00'],
]);

it('saves a birth date in any clear form and refuses one that could be two days (USER-104)', function (string $sent, int $status, ?string $saved) {
    $user = User::factory()->create(['birth_date' => null]);

    actingAsAccount($user)->putJson("/api/users/{$user->id}", ['birth_date' => $sent])->assertStatus($status);

    expect(DB::table('users')->where('id', $user->id)->value('birth_date'))->toBe($saved);
})->with([
    'the plain form' => ['2000-01-02', 200, '2000-01-02'],
    'slashes, month first' => ['01/02/2000', 200, '2000-01-02'],
    'words' => ['1 January 2000', 200, '2000-01-01'],
    'a time without a zone' => ['2000-01-02 10:00:00', 200, '2000-01-02'],
    'midnight with a zone' => ['2000-01-02T00:00:00Z', 200, '2000-01-02'],
    'another time with a zone' => ['2000-01-01T22:00:00Z', 422, null],
    'day first' => ['31/12/2000', 422, null],
]);

it('lists what older bugs may have left on organizations (ORG-101, ORG-103)', function () {
    $organization = Organization::factory()->create(['open_at' => '9 AM']);
    Organization::factory()->create();
    $suspect = offerFor($organization, ['usage_limit' => 5]);
    $later = offerFor($organization, ['usage_limit' => 5]);
    DB::table('offers')->where('id', $later->id)->update(['created_at' => now()->addHour()]);

    $this->artisan('organizations:report-suspect-data')
        ->expectsOutputToContain('1 offers may')
        ->expectsOutputToContain('1 organizations have')
        ->assertSuccessful();

    expect($suspect->refresh()->usage_limit)->toBe(5);
});
