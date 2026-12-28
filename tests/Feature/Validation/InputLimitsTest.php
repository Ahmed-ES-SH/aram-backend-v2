<?php

use App\Models\About;
use App\Models\Card;
use App\Models\CardCategory;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\FooterList;
use App\Models\Keyword;
use App\Models\Message;
use App\Models\PromoterRatio;
use App\Models\QuestionAnswer;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\WebsiteVideo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/*
 * What a column cannot hold answers 422, not 500. Each limit is checked at its maximum and one above.
 */

beforeEach(function () {
    Storage::fake('public');
    Queue::fake();
});

function limitsAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

function limitsIcons(): array
{
    return ['title_en' => 'A', 'title_ar' => 'أ', 'bg_color' => '#fff', 'icon_name' => 'i', 'image' => 'https://example.test/x.png'];
}

function limitsCard(): Card
{
    return Card::forceCreate(['title' => 'Card', 'description' => 'Text', 'price' => 10, 'duration' => 12, 'image' => 'x.png', 'category_id' => CardCategory::forceCreate(limitsIcons())->id]);
}

function limitsCoupon(array $attributes = []): Coupon
{
    return Coupon::create($attributes + [
        'title' => 'Coupon', 'description' => 'Text', 'code' => uniqid(), 'type' => 'general', 'benefit_type' => 'fixed', 'discount_value' => 5,
        'status' => 'active', 'category_id' => Category::forceCreate(limitsIcons())->id, 'start_date' => '2026-01-01', 'end_date' => '2030-01-01',
    ]);
}

function signUpFields(): array
{
    return ['name' => 'New user', 'email' => 'new@example.com', 'password' => 'long-password', 'phone' => '96890000001', 'gender' => 'male', 'birth_date' => '2000-01-02'];
}

function newCouponFields(): array
{
    return [
        'title' => 'Coupon', 'description' => 'Text', 'code' => uniqid(), 'type' => 'general', 'benefit_type' => 'fixed', 'status' => 'active',
        'category_id' => Category::forceCreate(limitsIcons())->id, 'start_date' => '2026-01-01', 'end_date' => '2030-01-01',
    ];
}

function newCardFields(): array
{
    return [
        'title' => 'Card', 'description' => 'Text', 'price' => 10, 'duration' => 12, 'active' => true,
        'category_id' => CardCategory::forceCreate(limitsIcons())->id, 'image' => UploadedFile::fake()->image('card.png'),
    ];
}

/** Method, URL and other fields of a request that is valid as it stands. */
function validRequest(string $form): array
{
    return match ($form) {
        'sign-up' => ['POST', '/api/register', signUpFields()],
        'user' => ['PUT', '/api/users/'.User::factory()->create()->id, []],
        'new card' => ['POST', '/api/dashboard/cards', newCardFields()],
        'card' => ['PUT', '/api/dashboard/cards/'.limitsCard()->id, []],
        'new coupon' => ['POST', '/api/dashboard/coupons', newCouponFields()],
        'coupon' => ['PUT', '/api/dashboard/coupons/'.limitsCoupon()->id, []],
        'ratios' => ['PUT', '/api/dashboard/promoter-ratios', PromoterRatio::forceCreate(['id' => 1])->only([])],
        'new faq' => ['POST', '/api/dashboard/faqs', ['question' => 'Q', 'answer' => 'A']],
        'faq' => ['PUT', '/api/dashboard/faqs/'.QuestionAnswer::create(['question' => 'Q', 'answer' => 'A'])->id, ['question' => 'Q', 'answer' => 'A']],
        'social accounts' => ['PUT', '/api/dashboard/social-accounts', SocialAccount::forceCreate(['id' => 1])->only([])],
        'about' => ['PUT', '/api/dashboard/about', About::forceCreate(['id' => 1])->only([])],
        'footer link' => ['POST', '/api/dashboard/footer-links', [
            'list_id' => FooterList::create(['title' => 'List'])->id, 'link_title_en' => 'Link', 'link_title_ar' => 'رابط', 'link_url' => 'https://example.test',
        ]],
        'video' => ['PUT', '/api/dashboard/website-videos', ['video_id' => WebsiteVideo::forceCreate(['video_id' => 'main', 'video_url' => 'https://example.test/v.mp4'])->video_id]],
        'bulk notification' => ['POST', '/api/dashboard/notifications/bulk', ['recipient_type' => 'user', 'user_ids' => [User::factory()->create()->id], 'content' => 'Text']],
    };
}

it('accepts the most a column holds and refuses more', function (string $form, string $field, mixed $most, mixed $tooMuch) {
    [$method, $uri, $fields] = validRequest($form);

    limitsAdmin()->json($method, $uri, [...$fields, $field => $tooMuch])->assertJsonValidationErrorFor($field);
    limitsAdmin()->json($method, $uri, [...$fields, $field => $most])->assertSuccessful();
})->with(fn () => [
    ['sign-up', 'name', str_repeat('ن', 255), str_repeat('ن', 256)],
    ['sign-up', 'country', str_repeat('ن', 255), str_repeat('ن', 256)],
    ['sign-up', 'email', 'new@example.com', str_repeat('a', 60).'@'.str_repeat('a.', 100).'com'],
    ['user', 'country', str_repeat('ن', 255), str_repeat('ن', 256)],
    ['user', 'failed_attempts', 2147483647, 2147483648],
    ['user', 'last_login_at', '2038-01-18T23:59:59Z', '2038-01-20'],
    ['new card', 'price', 999999.99, 1000000],
    ['new card', 'price_before_discount', 999999.99, 1000000],
    ['new card', 'order', 2147483647, 2147483648],
    ['card', 'price', 999999.99, 1000000],
    ['card', 'price_before_discount', 999999.99, 1000000],
    ['card', 'order', 2147483647, 2147483648],
    ['new coupon', 'discount_value', 99999999.99, 100000000],
    ['new coupon', 'usage_limit', 2147483647, 2147483648],
    ['coupon', 'discount_value', 99999999.99, 100000000],
    ['coupon', 'usage_limit', 2147483647, 2147483648],
    ['ratios', 'signup_ratio', 99999999.99, 100000000],
    ['ratios', 'purchase_ratio', 99999999.99, 100000000],
    ['ratios', 'visit_ratio', 99999999.99, 100000000],
    ['ratios', 'service_ratio', 99999999.99, 100000000],
    ['social accounts', 'official_account', str_repeat('a', 255), str_repeat('a', 256)],
    ['social accounts', 'tiktok_account', str_repeat('a', 255), str_repeat('a', 256)],
    ['about', 'first_section_title_ar', str_repeat('ن', 255), str_repeat('ن', 256)],
    ['about', 'fourth_section_title_en', str_repeat('a', 255), str_repeat('a', 256)],
    ['footer link', 'link_title_en', str_repeat('a', 255), str_repeat('a', 256)],
    ['footer link', 'link_title_ar', str_repeat('ن', 255), str_repeat('ن', 256)],
    ['video', 'aspect_ratio', str_repeat('1', 255), str_repeat('1', 256)],
    ['bulk notification', 'content', str_repeat('ن', 5000), str_repeat('ن', 5001)],
]);

it('refuses a value of the wrong kind', function (string $form, string $field, mixed $value) {
    [$method, $uri, $fields] = validRequest($form);

    limitsAdmin()->json($method, $uri, [...$fields, $field => $value])->assertJsonValidationErrorFor($field);
})->with([
    'no role on sign-up' => ['sign-up', 'role', null],
    'failed attempts in words' => ['user', 'failed_attempts', 'many'],
    'negative failed attempts' => ['user', 'failed_attempts', -1],
    'no failed attempts' => ['user', 'failed_attempts', null],
    'a last login that is no date' => ['user', 'last_login_at', 'soon'],
    'no visibility on a new FAQ' => ['new faq', 'is_visible', null],
    'no visibility on an FAQ' => ['faq', 'is_visible', null],
    'no state on a social account' => ['social accounts', 'gmail_state', null],
]);

it('signs up a user without a role, and lets an admin pick one', function () {
    $this->postJson('/api/register', signUpFields())->assertSuccessful();
    limitsAdmin()->postJson('/api/users', [...signUpFields(), 'name' => 'Second', 'email' => 'second@example.com', 'phone' => '96890000002', 'role' => 'admin'])->assertSuccessful();

    expect(User::firstWhere('email', 'new@example.com')->role)->toBe('user')
        ->and(User::firstWhere('email', 'second@example.com')->role)->toBe('admin');
});

it('saves a last login sent with a zone in UTC, and clears it', function () {
    $user = User::factory()->create();

    limitsAdmin()->putJson("/api/users/{$user->id}", ['last_login_at' => '2026-12-01T12:00:00+04:00'])->assertOk();
    expect($user->refresh()->last_login_at->toIso8601ZuluString())->toBe('2026-12-01T08:00:00Z');

    limitsAdmin()->putJson("/api/users/{$user->id}", ['last_login_at' => null])->assertOk();
    expect($user->refresh()->last_login_at)->toBeNull();
});

it('attaches a keyword sent twice once', function () {
    $keyword = Keyword::create(['title' => 'health']);

    limitsAdmin()->postJson('/api/dashboard/cards', [...newCardFields(), 'keywords' => [['id' => $keyword->id], ['id' => $keyword->id]]])
        ->assertCreated()->assertJsonCount(1, 'data.keywords');
});

describe('percentage coupons', function () {
    it('takes at most 100 on create', function () {
        $fields = [...newCouponFields(), 'benefit_type' => 'percentage'];

        limitsAdmin()->postJson('/api/dashboard/coupons', [...$fields, 'discount_value' => 100.01])->assertJsonValidationErrorFor('discount_value');
        limitsAdmin()->postJson('/api/dashboard/coupons', [...$fields, 'discount_value' => 100])->assertSuccessful();
    });

    it('refuses an update that makes the percentage more than 100', function (array $saved, array $change) {
        $coupon = limitsCoupon($saved);

        limitsAdmin()->putJson("/api/dashboard/coupons/{$coupon->id}", $change)->assertJsonValidationErrorFor('discount_value');
        expect($coupon->fresh()->only(array_keys($saved)))->toEqual($coupon->only(array_keys($saved)));
    })->with([
        'a new value' => [['benefit_type' => 'percentage', 'discount_value' => 50], ['discount_value' => 150]],
        'a new type' => [['benefit_type' => 'fixed', 'discount_value' => 150], ['benefit_type' => 'percentage']],
    ]);

    it('keeps a saved one over 100 editable', function (array $change) {
        $coupon = limitsCoupon(['benefit_type' => 'percentage', 'discount_value' => 150]);

        limitsAdmin()->putJson("/api/dashboard/coupons/{$coupon->id}", $change)->assertOk();
        expect($coupon->fresh())->title->toBe('New title')->discount_value->toEqual(150);
    })->with([
        'other fields' => [['title' => 'New title']],
        'the whole form sent back' => [['title' => 'New title', 'benefit_type' => 'percentage', 'discount_value' => 150]],
    ]);
});

it('empties an about text', function () {
    About::forceCreate(['id' => 1, 'first_section_title_en' => 'Title', 'first_section_content_ar' => 'نص', 'second_section_title_en' => 'Kept']);

    limitsAdmin()->putJson('/api/dashboard/about', ['first_section_title_en' => null, 'first_section_content_ar' => ''])->assertOk();

    expect(About::find(1))->first_section_title_en->toBeNull()->first_section_content_ar->toBeNull()->second_section_title_en->toBe('Kept');
});

it('takes a chat message of 5,000 characters and refuses a longer one', function (string $character) {
    Event::fake();
    [$sender, $receiver] = User::factory()->count(2)->create();
    $conversation = chatBetween($sender, $receiver);
    $send = fn (int $length) => actingAsAccount($sender)->postJson('/api/messages', [
        'conversation_id' => $conversation->id, 'message_type' => 'text', 'message' => str_repeat($character, $length),
    ]);

    $send(5001)->assertJsonValidationErrorFor('message');
    $send(5000)->assertCreated();
    expect(mb_strlen(Message::sole()->message))->toBe(5000);
})->with(['ن', '😀']);
