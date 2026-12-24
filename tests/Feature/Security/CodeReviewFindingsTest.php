<?php

use App\Models\Appointment;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleComment;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CouponUser;
use App\Models\Organization;
use App\Models\User;
use App\Services\Auth\GoogleSignInCodeService;
use App\Services\Marketing\CouponUsageService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/*
 * Regression tests for the findings of the code review of 2026-12-22.
 */

function reviewArticle(): Article
{
    $category = ArticleCategory::forceCreate([
        'title_ar' => 'أخبار', 'title_en' => 'News', 'bg_color' => '#ffffff', 'icon_name' => 'news', 'image' => 'news.png',
    ]);

    return Article::forceCreate([
        'title_ar' => 'مقال', 'title_en' => 'Article', 'content_ar' => 'نص', 'content_en' => 'Text', 'status' => 'published',
        'category_id' => $category->id, 'author_id' => User::factory()->create(['email' => 'author@example.test'])->id,
    ]);
}

it('refuses to book a time the organization blocked, and leaves it off the free slots', function () {
    Mail::fake();
    $organization = Organization::factory()->create();
    $day = now()->addDay()->format('Y-m-d');
    // How blockTimes stores a blocked time.
    Appointment::forceCreate([
        'user_id' => null, 'organization_id' => $organization->id, 'status' => 'cancelled_by_org', 'is_paid' => 0,
        'start_time' => "$day 10:00:00", 'end_time' => "$day 10:30:00",
    ]);

    $this->getJson("/api/organizations/{$organization->id}/available-times?date=$day")
        ->assertJsonMissing(['10:00']);
    $allTimes = collect($this->getJson("/api/organizations/{$organization->id}/all-times?date=$day")->json('data.all_times'));
    expect($allTimes->firstWhere('time', '10:00')['status'])->toBe('booked');
    actingAsAccount(User::factory()->create())
        ->postJson("/api/organizations/{$organization->id}/appointments", ['start_time' => "$day 10:00", 'is_paid' => 0])
        ->assertStatus(409);
});

it('answers 422 for a badly formatted date on the appointments list', function () {
    $user = User::factory()->create();

    actingAsAccount($user)->getJson("/api/accounts/user/{$user->id}/appointments?date=21-12-2026")->assertUnprocessable();
});

it('refuses a Google sign-in code while another request is redeeming it', function () {
    $code = app(GoogleSignInCodeService::class)->issue(User::factory()->create());
    $lock = Cache::lock('google-sign-in:'.hash('sha256', $code).':redeem', 10);
    $lock->get();

    $this->postJson('/api/auth/google/exchange', ['code' => $code])->assertUnprocessable();

    // The refused request didn't use the code up: the one that holds the lock still can.
    $lock->release();
    $this->postJson('/api/auth/google/exchange', ['code' => $code])->assertOk();
});

it('does not cache a public answer when the request has a parameter the route does not read', function () {
    Category::create(['title_en' => 'Health', 'title_ar' => 'صحة', 'bg_color' => '#fff', 'icon_name' => 'h', 'image' => 'h.png', 'is_active' => true]);
    $this->getJson('/api/categories/all?junk=1')->assertOk();

    expect(queriesFor(fn () => $this->getJson('/api/categories/all?junk=1')->assertOk()))->toBeGreaterThan(0);
});

it('shows guests only the author\'s name and picture on public articles', function (string $path) {
    $article = reviewArticle();

    $response = $this->getJson(str_replace('{id}', (string) $article->id, $path))->assertOk();

    expect($response->getContent())->not->toContain('author@example.test');
})->with(['random' => '/api/articles/random', 'one article' => '/api/articles/{id}']);

it('refuses an organization editing the comment of the user who has the same id', function () {
    $author = User::factory()->create(['id' => 9100]);
    $comment = ArticleComment::create(['content' => 'Mine', 'article_id' => reviewArticle()->id, 'user_id' => $author->id]);
    $organization = Organization::factory()->create(['id' => $author->id]);

    actingAsAccount($organization)->putJson("/api/comments/{$comment->id}", ['content' => 'Changed'])->assertForbidden();

    expect($comment->fresh()->content)->toBe('Mine');
});

it('refuses a user who has used up their own allowance of a coupon', function () {
    $category = Category::forceCreate(['title_en' => 'Food', 'title_ar' => 'طعام', 'bg_color' => '#fff', 'icon_name' => 'f', 'image' => 'f.png']);
    $coupon = Coupon::create([
        'title' => 'Coupon', 'description' => 'Text', 'code' => 'C'.uniqid(), 'type' => 'user',
        'benefit_type' => 'fixed', 'discount_value' => 10, 'status' => 'active', 'category_id' => $category->id,
    ]);
    $user = User::factory()->create();
    CouponUser::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'usage_limit' => 1, 'current_usage' => 0]);
    $usage = app(CouponUsageService::class);

    $usage->apply($user, $coupon);

    expect(fn () => $usage->apply($user, $coupon))->toThrow(Exception::class, 'You have used this coupon as many times as you may.');
});
