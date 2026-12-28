<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * How many database queries the callback runs.
 */
function queriesFor(callable $request): int
{
    Illuminate\Support\Facades\DB::flushQueryLog();
    Illuminate\Support\Facades\DB::enableQueryLog();
    $request();
    $count = count(Illuminate\Support\Facades\DB::getQueryLog());
    Illuminate\Support\Facades\DB::disableQueryLog();

    return $count;
}

/**
 * Sign in with a real Sanctum token. Organizations aren't Authenticatable, so
 * Sanctum::actingAs() can't take them; a token works for both account types.
 */
function actingAsAccount(Illuminate\Database\Eloquent\Model $account): Tests\TestCase
{
    app('auth')->forgetGuards();

    return test()->withToken($account->createToken('test')->plainTextToken);
}

/**
 * A published service page with one gallery image, for the Services tests.
 */
function servicePage(): App\Models\ServicePage
{
    $page = App\Models\ServicePage::forceCreate([
        'slug' => 'logo-design', 'order' => 1, 'status' => 'active', 'type' => 'one_time',
        'payment_type' => 'after_deal', 'price' => 100, 'price_before_discount' => 100,
    ]);
    // The order resource shows the page's first gallery image.
    App\Models\ServicePageGalleryImage::forceCreate([
        'service_page_id' => $page->id, 'path' => 'logo.png', 'alt_ar' => 'شعار', 'alt_en' => 'Logo',
    ]);

    return $page;
}

function orderWithTracking(App\Models\User $owner): App\Models\ServiceOrder
{
    $order = App\Models\ServiceOrder::forceCreate([
        'service_page_id' => servicePage()->id, 'user_id' => $owner->id, 'user_type' => 'user',
        'status' => 'pending', 'payment_status' => 'pending',
    ]);
    $invoice = App\Models\Invoice::forceCreate([
        'invoice_number' => fake()->uuid(), 'invoice_type' => 'service', 'total_invoice' => 100,
        'owner_id' => $owner->id, 'owner_type' => 'user',
    ]);
    App\Models\ServiceTracking::forceCreate([
        'service_id' => $order->service_page_id, 'service_order_id' => $order->id, 'invoice_id' => $invoice->id,
        'user_id' => $owner->id, 'user_type' => 'user', 'status' => 'pending', 'current_phase' => 'initiation',
    ]);

    return $order;
}

/**
 * A conversation between two users.
 */
function chatBetween(App\Models\User $one, App\Models\User $two): App\Models\Conversation
{
    return App\Models\Conversation::create([
        'participant_one_type' => App\Models\User::class, 'participant_one_id' => $one->id,
        'participant_two_type' => App\Models\User::class, 'participant_two_id' => $two->id,
    ]);
}

/**
 * A current offer of an organization, for the Organizations tests.
 */
function offerFor(App\Models\Organization $organization, array $attributes = []): App\Models\Offer
{
    $category = App\Models\Category::create(['title_en' => 'Dental', 'title_ar' => 'Dental', 'bg_color' => '#fff', 'icon_name' => 'tooth', 'image' => 'x.png']);

    return App\Models\Offer::create([
        'title' => 'Ten off', 'discount_type' => 'percentage', 'discount_value' => 10, 'status' => 'active',
        'start_date' => now('Asia/Muscat')->toDateString(), 'end_date' => now('Asia/Muscat')->addMonth()->toDateString(),
        'organization_id' => $organization->id, 'category_id' => $category->id, ...$attributes,
    ]);
}
