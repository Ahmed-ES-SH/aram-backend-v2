<?php

use App\Models\Appointment;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\HomePage;
use App\Models\Invoice;
use App\Models\Offer;
use App\Models\Organization;
use App\Models\Promoter;
use App\Models\PromotionActivity;
use App\Models\ServiceForm;
use App\Models\ServiceFormSubmission;
use App\Models\ServiceOrder;
use App\Models\ServicePage;
use App\Models\ServiceTracking;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WithdrawRequest;

/*
 * Filters and page links of the lists, across domains.
 */

function listAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin', 'name' => 'List admin']));
}

function listedServicePage(): ServicePage
{
    return ServicePage::forceCreate([
        'slug' => 'page-'.uniqid(), 'order' => 1, 'status' => 'active', 'type' => 'one_time', 'payment_type' => 'direct',
        'price' => 100, 'price_before_discount' => 100, 'is_active' => true,
    ]);
}

function listedOrder(User $owner): ServiceOrder
{
    return ServiceOrder::forceCreate([
        'service_page_id' => listedServicePage()->id, 'user_id' => $owner->id, 'user_type' => 'user', 'status' => 'pending', 'payment_status' => 'pending',
    ]);
}

function listedTracking(User $owner): ServiceTracking
{
    $order = listedOrder($owner);
    $invoice = Invoice::forceCreate([
        'invoice_number' => fake()->uuid(), 'invoice_type' => 'service', 'total_invoice' => 100, 'owner_id' => $owner->id, 'owner_type' => 'user',
    ]);

    return ServiceTracking::forceCreate([
        'service_id' => $order->service_page_id, 'service_order_id' => $order->id, 'invoice_id' => $invoice->id,
        'user_id' => $owner->id, 'user_type' => 'user', 'status' => 'pending', 'current_phase' => 'initiation',
    ]);
}

function listedSubmission(User $owner): ServiceFormSubmission
{
    $form = ServiceForm::create(['service_page_id' => listedServicePage()->id, 'name_ar' => 'نموذج', 'name_en' => 'Form']);

    return ServiceFormSubmission::forceCreate(['service_form_id' => $form->id, 'user_id' => $owner->id, 'user_type' => 'user', 'status' => 'pending']);
}

function listedOffer(array $attributes = []): Offer
{
    return offerFor(Organization::factory()->create(['active' => true]), $attributes);
}

it('keeps every filter in the link to the next page', function (int $rows, Closure $save, string $uri, string $filters, string $link = 'pagination.next_page_url') {
    $owner = User::factory()->create();
    foreach (range(1, $rows) as $ignored) {
        $save($owner);
    }

    $next = listAdmin()->getJson(str_replace('{owner}', $owner->id, "{$uri}?{$filters}"))->assertOk()->json($link);

    parse_str(parse_url($next, PHP_URL_QUERY), $inLink);
    parse_str(str_replace('{owner}', $owner->id, $filters), $sent);
    expect($inLink)->toEqualCanonicalizing([...$sent, 'page' => '2']);
})->with([
    'users' => [31, fn () => User::factory()->create(['name' => 'Sami']), '/api/dashboard/users/search', 'query=Sami'],
    'organizations' => [26, fn () => Organization::factory()->create(['title' => 'Clinic '.uniqid()]), '/api/dashboard/organizations/table', 'query=Clinic'],
    'offers (admin)' => [2, fn () => listedOffer(), '/api/dashboard/offers', 'status=active&discount_type=percentage&per_page=1'],
    'offers (public)' => [2, fn () => listedOffer(), '/api/offers', 'sort_by=newest&per_page=1'],
    'appointments' => [11, fn (User $owner) => Appointment::factory()->create(['user_id' => $owner->id]), '/api/accounts/user/{owner}/appointments', 'status=pending'],
    'transactions of another account' => [16, fn (User $owner) => Transaction::forceCreate([
        'user_id' => $owner->id, 'account_type' => 'user', 'type' => 'deposit', 'amount' => 1, 'direction' => 'in',
    ]), '/api/transactions', 'user_id={owner}&type=user'],
    'withdraw requests' => [21, fn (User $owner) => WithdrawRequest::forceCreate([
        'user_id' => $owner->id, 'account_type' => 'user', 'amount' => 1, 'bank_number' => '1', 'status' => 'pending',
    ]), '/api/dashboard/withdraw-requests', 'status=pending', 'next_page_url'],
    'service pages' => [2, fn () => listedServicePage(), '/api/dashboard/service-pages', 'status=active&min_price=1&per_page=1'],
    'service forms' => [2, fn (User $owner) => listedSubmission($owner), '/api/dashboard/service-forms', 'search=Form&per_page=1'],
    'service form submissions' => [2, fn (User $owner) => listedSubmission($owner), '/api/service-form-submissions', 'status=pending&per_page=1'],
    'service orders' => [2, fn (User $owner) => listedOrder($owner), '/api/dashboard/service-orders', 'status=pending&per_page=1'],
    'service trackings' => [2, fn (User $owner) => listedTracking($owner), '/api/dashboard/service-trackings', 'status=pending&per_page=1', 'data.next_page_url'],
]);

it('keeps the filters in the link of the caller\'s own trackings', function () {
    $owner = User::factory()->create();
    listedTracking($owner);
    listedTracking($owner);

    $next = actingAsAccount($owner)->getJson('/api/service-trackings/mine?status=pending&per_page=1')->assertOk()->json('data.next_page_url');

    expect($next)->toContain('status=pending')->toContain('page=2');
});

it('reads an empty filter as no filter', function (string $uri, string $names, Closure $save, string $total) {
    $save(User::factory()->create());
    $query = collect(explode(' ', $names))->map(fn (string $name) => "{$name}=")->implode('&');

    expect(listAdmin()->getJson("{$uri}?{$query}")->assertOk()->json($total))->not->toBeEmpty();
})->with([
    'public service pages' => ['/api/service-pages', 'category_id type min_price max_price is_active search', fn () => listedServicePage(), 'data'],
    'service pages' => ['/api/dashboard/service-pages', 'category_id type status is_active min_price max_price search from_date to_date', fn () => listedServicePage(), 'data'],
    'service forms' => ['/api/dashboard/service-forms', 'service_page_id is_active search', fn (User $owner) => listedSubmission($owner), 'data'],
    'form submissions' => ['/api/service-form-submissions', 'service_form_id status user_type from_date to_date', fn (User $owner) => listedSubmission($owner), 'data'],
    'submission statistics' => ['/api/service-form-submission-statistics', 'service_form_id from_date to_date', fn (User $owner) => listedSubmission($owner), 'data.total'],
    'trackings' => ['/api/dashboard/service-trackings', 'status current_phase service_id user_type user_id from_date to_date', fn (User $owner) => listedTracking($owner), 'data.data'],
    'tracking statistics' => ['/api/dashboard/service-trackings/statistics', 'from_date to_date', fn (User $owner) => listedTracking($owner), 'data.total'],
]);

it('reads an empty filter as no filter in the caller\'s own lists', function (string $uri, Closure $save, string $rows) {
    $owner = User::factory()->create();
    $save($owner);

    actingAsAccount($owner)->getJson(str_replace('{owner}', $owner->id, $uri))->assertOk()->assertJsonCount(1, $rows);
})->with([
    'trackings' => ['/api/service-trackings/mine?status=&current_phase=', fn (User $owner) => listedTracking($owner), 'data.data'],
    'appointments' => ['/api/accounts/user/{owner}/appointments?status=', fn (User $owner) => Appointment::factory()->create(['user_id' => $owner->id]), 'data'],
]);

it('finds the coupons and offers whose dates touch the range', function (string $uri, Closure $save, string $from, string $to) {
    $covers = $save('2026-01-01', '2026-12-31');
    $startsInside = $save('2026-06-20', '2026-12-31');
    $endsOnFirstDay = $save('2026-01-01', '2026-06-01');
    $before = $save('2026-01-01', '2026-05-31');
    $after = $save('2026-07-01', '2026-12-31');
    $ids = fn (string $query) => listAdmin()->getJson("{$uri}?{$query}")->assertOk()->json('data.*.id');

    expect($ids("{$from}=2026-06-01&{$to}=2026-06-30"))->toEqualCanonicalizing([$covers, $startsInside, $endsOnFirstDay])
        ->and($ids("{$from}=2026-06-01"))->toEqualCanonicalizing([$covers, $startsInside, $endsOnFirstDay, $after])
        ->and($ids("{$to}=2026-06-30"))->toEqualCanonicalizing([$covers, $startsInside, $endsOnFirstDay, $before]);
})->with([
    'coupons' => ['/api/dashboard/coupons', fn (?string $start, ?string $end) => listedCoupon($start, $end)->id, 'dateFrom', 'dateTo'],
    'offers' => ['/api/dashboard/offers', fn (string $start, string $end) => listedOffer(['start_date' => $start, 'end_date' => $end])->id, 'start_date', 'end_date'],
]);

function listedCoupon(?string $start, ?string $end): Coupon
{
    $category = Category::forceCreate(['title_en' => 'Food', 'title_ar' => 'طعام', 'bg_color' => '#fff', 'icon_name' => 'i', 'image' => 'x.png']);

    return Coupon::create([
        'title' => 'Coupon', 'description' => 'Text', 'code' => uniqid(), 'type' => 'general', 'benefit_type' => 'fixed', 'discount_value' => 5,
        'status' => 'active', 'category_id' => $category->id, 'start_date' => $start, 'end_date' => $end,
    ]);
}

it('counts a coupon without dates as valid in any range', function () {
    $coupon = listedCoupon(null, null);

    expect(listAdmin()->getJson('/api/dashboard/coupons?dateFrom=2026-06-01&dateTo=2026-06-30')->assertOk()->json('data.*.id'))->toBe([$coupon->id]);
});

it('lists the admin\'s offers newest first', function () {
    $older = listedOffer(['title' => 'Older']);
    $older->forceFill(['created_at' => now()->subDay()])->save();
    $first = listedOffer(['title' => 'Same second']);
    $second = listedOffer(['title' => 'Same second']);
    Offer::whereKey([$first->id, $second->id])->update(['created_at' => now()]);

    expect(listAdmin()->getJson('/api/dashboard/offers')->assertOk()->json('data.*.id'))->toBe([$second->id, $first->id, $older->id]);
});

it('leaves promoters whose account was deleted out of the search and the count', function () {
    $promoters = collect(['kept', 'deleted'])->mapWithKeys(fn (string $name) => [$name => Promoter::create([
        'promoter_type' => 'user', 'promoter_id' => User::factory()->create()->id, 'referral_code' => "code-{$name}", 'status' => 'active',
    ])]);
    User::whereKey($promoters['deleted']->promoter_id)->delete();

    expect(listAdmin()->getJson('/api/dashboard/promoters/search?query=code-')->assertOk()->json('data.*.id'))->toBe([$promoters['kept']->id])
        ->and(listAdmin()->getJson('/api/dashboard/stats')->assertOk()->json('data.promotersCount'))->toBe(1);
});

it('says whether a top promoter is a user or an organization', function () {
    $organization = Organization::factory()->create();
    Promoter::create(['promoter_type' => 'organization', 'promoter_id' => $organization->id, 'referral_code' => 'top', 'status' => 'active']);
    PromotionActivity::forceCreate([
        'promoter_type' => 'organization', 'promoter_id' => $organization->id, 'activity_type' => 'purchase', 'commission_amount' => 5, 'is_active' => true,
        'ref_code' => 'top', 'activity_at' => now(),
    ]);

    expect(listAdmin()->getJson('/api/dashboard/promoters/top')->assertOk()->json('data.data.0'))
        ->id->toBe($organization->id)
        ->promoter_type->toBe('organization');
});

it('returns every column of a home section for an empty limit_number', function () {
    HomePage::forceCreate(['id' => 1, 'column_1' => 'First', 'column_29' => 'Last']);

    $this->getJson('/api/home-sections/1?limit_number=')->assertOk()
        ->assertJsonPath('data.column_1', 'First')->assertJsonPath('data.column_29', 'Last');
});

it('requires a state of 1 or 0 in the by-state lists', function (string $uri) {
    listAdmin()->getJson($uri)->assertJsonValidationErrorFor('state');
    listAdmin()->getJson("{$uri}?state=maybe")->assertJsonValidationErrorFor('state');
    listAdmin()->getJson("{$uri}?state=1")->assertNotFound();
})->with(['/api/categories/by-state', '/api/categories-by-state', '/api/dashboard/sub-categories/by-state', '/api/sub-categories-by-state']);
