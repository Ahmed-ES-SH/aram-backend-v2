<?php

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleComment;
use App\Models\Card;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CouponOrganization;
use App\Models\CouponUsage;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

function organizationCoupon(): Coupon
{
    $category = Category::forceCreate(['title_en' => 'Food', 'title_ar' => 'طعام', 'bg_color' => '#fff', 'icon_name' => 'f', 'image' => 'f.png']);

    return Coupon::create([
        'title' => 'Coupon', 'description' => 'Text', 'code' => 'ORG'.uniqid(), 'type' => 'organization',
        'benefit_type' => 'fixed', 'discount_value' => 10, 'status' => 'active', 'category_id' => $category->id,
    ]);
}

function commentArticle(string $status): Article
{
    $category = ArticleCategory::forceCreate([
        'title_ar' => 'أخبار', 'title_en' => 'News', 'bg_color' => '#ffffff', 'icon_name' => 'news', 'image' => 'news.png',
    ]);

    return Article::forceCreate([
        'title_ar' => 'مقال', 'title_en' => 'Article', 'content_ar' => 'نص', 'content_en' => 'Text', 'status' => $status,
        'category_id' => $category->id, 'author_id' => User::factory()->create()->id,
    ]);
}

describe('super admins (ADM-3)', function () {
    it('gives a super admin the same admin pages and alerts as an admin', function () {
        Event::fake();
        $superAdmin = User::factory()->create(['id' => 1, 'role' => 'super_admin']);

        actingAsAccount($superAdmin)->getJson('/api/dashboard/members')->assertStatus(404);

        $this->postJson('/api/service-messages', [
            'name' => 'Guest', 'email' => 'guest@example.com', 'phone' => '0100000000',
            'message' => 'Hello there', 'service_page_id' => servicePage()->id,
        ])->assertCreated();

        expect(Notification::where('recipient_type', 'user')->where('recipient_id', $superAdmin->id)->count())->toBe(1);
    });
});

describe('organization coupons (MKT-2)', function () {
    it('lets an organization use a coupon given to it, and records the use under the organization', function () {
        $coupon = organizationCoupon();
        $organization = Organization::factory()->create();
        CouponOrganization::create(['coupon_id' => $coupon->id, 'organization_id' => $organization->id, 'current_usage' => 0]);

        actingAsAccount($organization)->postJson('/api/coupons/check', ['code' => $coupon->code])->assertOk();

        expect(CouponUsage::sole())->user_id->toBeNull()->organization_id->toBe($organization->id)
            ->and(CouponOrganization::sole()->current_usage)->toBe(1);
    });

    it('refuses an organization the coupon was not given to with 403, not a server error', function () {
        actingAsAccount(Organization::factory()->create())
            ->postJson('/api/coupons/check', ['code' => organizationCoupon()->code])
            ->assertForbidden();
    });
});

describe('switched-off cards (CARD-1)', function () {
    it('hides a switched-off card from guests and users, but not from admins', function () {
        $categoryId = DB::table('card_categories')->insertGetId([
            'title_en' => 'Gold', 'title_ar' => 'ذهبي', 'bg_color' => '#000', 'icon_name' => 'star', 'image' => 'x.png',
        ]);
        $card = Card::forceCreate([
            'title' => 'Draft card', 'description' => 'd', 'price_before_discount' => 10, 'price' => 10,
            'duration' => '12 months', 'image' => 'x.png', 'active' => false, 'category_id' => $categoryId,
        ]);

        $this->getJson("/api/cards/{$card->id}")->assertNotFound();
        actingAsAccount(User::factory()->create())->getJson("/api/cards/{$card->id}")->assertNotFound();
        actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson("/api/cards/{$card->id}")->assertOk();
    });
});

describe('article comments (BLOG-1)', function () {
    it('refuses to read or write comments on an unpublished article', function (string $status) {
        $article = commentArticle($status);
        ArticleComment::forceCreate(['article_id' => $article->id, 'user_id' => User::factory()->create()->id, 'content' => 'Early']);

        $reader = actingAsAccount(User::factory()->create());
        $reader->getJson("/api/articles/{$article->id}/comments")->assertUnprocessable();
        $reader->postJson("/api/articles/{$article->id}/comments", ['content' => 'Hi'])->assertUnprocessable();

        expect(ArticleComment::count())->toBe(1);
    })->with(['draft', 'archived']);

    it('refuses a reply to a comment of another article', function () {
        [$article, $other] = [commentArticle('published'), commentArticle('published')];
        $foreign = ArticleComment::forceCreate(['article_id' => $other->id, 'user_id' => User::factory()->create()->id, 'content' => 'There']);
        $local = ArticleComment::forceCreate(['article_id' => $article->id, 'user_id' => User::factory()->create()->id, 'content' => 'Here']);
        $reply = fn (ArticleComment $parent) => actingAsAccount(User::factory()->create())
            ->postJson("/api/articles/{$article->id}/comments", ['content' => 'Reply', 'parent_id' => $parent->id]);

        $reply($foreign)->assertUnprocessable()->assertJsonValidationErrorFor('parent_id');
        $reply($local)->assertCreated();
    });
});

describe('Google sign-in state (AUTH-4)', function () {
    it('sends the frontend\'s state to Google and hands it back on the callback', function () {
        $state = str_repeat('a1', 16);

        $toGoogle = $this->get('/api/auth/google/redirect?state='.$state)->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url((string) $toGoogle, PHP_URL_QUERY), $sent);

        $googleUser = (new GoogleUser)->setRaw(['email_verified' => true])
            ->map(['id' => 'g-state', 'name' => 'Google Person', 'email' => 'state@example.com', 'avatar' => null]);
        Socialite::shouldReceive('driver->stateless->user')->andReturn($googleUser);
        $toFrontend = $this->get('/api/auth/google/callback?state='.$state)->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url((string) $toFrontend, PHP_URL_QUERY), $returned);

        expect($sent['state'])->toBe($state)
            ->and($returned)->toHaveKey('code')->and($returned['state'])->toBe($state);
    });

    it('refuses a state that is not a plain random value', function () {
        $this->getJson('/api/auth/google/redirect?state='.urlencode('short<script>'))->assertUnprocessable();
    });
});

describe('server error answers (ADM-2)', function () {
    it('answers a server error with a fixed message, and keeps 4xx messages', function (int $status, int $expected, string $message) {
        $responder = new class
        {
            use ApiResponse;

            public function fail(string $message, int $status)
            {
                return $this->errorResponse($message, $status);
            }
        };

        $response = $responder->fail('SQLSTATE[42S22]: Column not found: users.secret', $status);

        expect($response->getStatusCode())->toBe($expected)
            ->and($response->getData(true)['message'])->toBe($message);
    })->with([
        'server error' => [500, 500, 'Something went wrong. Please try again later.'],
        'exception code that is no HTTP status' => [23000, 500, 'Something went wrong. Please try again later.'],
        'client error' => [422, 422, 'SQLSTATE[42S22]: Column not found: users.secret'],
    ]);
});
