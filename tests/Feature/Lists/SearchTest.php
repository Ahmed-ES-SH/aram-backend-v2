<?php

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Card;
use App\Models\CardCategory;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Keyword;
use App\Models\Member;
use App\Models\Organization;
use App\Models\Promoter;
use App\Models\ServiceCategory;
use App\Models\ServiceForm;
use App\Models\ServicePage;
use App\Models\SubCategory;
use App\Models\User;
use App\Support\Helpers\TextNormalizer;
use Illuminate\Support\Facades\DB;

/*
 * Every search goes through TextNormalizer, so the same term finds the same text in each list.
 */

const TITLED = ['bg_color' => '#fff', 'icon_name' => 'i', 'image' => 'https://example.test/x.png'];

/** [search URL up to the term, function that saves a row holding the given text] */
dataset('searches', [
    'users' => ['/api/dashboard/users/search?query=', fn (string $text) => User::factory()->create(['name' => $text])],
    'organizations' => ['/api/dashboard/organizations/table?query=', fn (string $text) => Organization::factory()->create(['title' => $text])],
    'promoters' => ['/api/dashboard/promoters/search?query=', fn (string $text) => Promoter::create([
        'promoter_type' => 'user', 'promoter_id' => User::factory()->create(['name' => $text])->id, 'referral_code' => uniqid(), 'status' => 'active',
    ])],
    'articles' => ['/api/articles/search?search_content=', fn (string $text) => Article::forceCreate([
        'title_ar' => 'مقال', 'title_en' => 'Article', 'content_ar' => $text, 'content_en' => 'Text', 'status' => 'published',
        'category_id' => ArticleCategory::forceCreate(TITLED + ['title_ar' => 'أ', 'title_en' => 'A'])->id, 'author_id' => User::factory()->create()->id,
    ])],
    'article categories' => ['/api/dashboard/article-categories/search?query=', fn (string $text) => ArticleCategory::forceCreate(TITLED + ['title_ar' => $text, 'title_en' => 'A'])],
    'cards' => ['/api/cards?query=', fn (string $text) => Card::forceCreate([
        'title' => $text, 'description' => 'Text', 'price' => 10, 'duration' => 12, 'image' => 'x.png', 'active' => true,
        'category_id' => CardCategory::forceCreate(TITLED + ['title_ar' => 'أ', 'title_en' => 'A', 'is_active' => true])->id,
    ])],
    'card categories' => ['/api/dashboard/card-categories/search?query=', fn (string $text) => CardCategory::forceCreate(TITLED + ['title_ar' => $text, 'title_en' => 'A'])],
    'categories' => ['/api/dashboard/categories/search?query=', fn (string $text) => Category::forceCreate(TITLED + ['title_ar' => $text, 'title_en' => 'A'])],
    'sub-categories' => ['/api/dashboard/sub-categories/search?query=', fn (string $text) => SubCategory::forceCreate(TITLED + [
        'title_ar' => $text, 'title_en' => 'A', 'parent_id' => Category::forceCreate(TITLED + ['title_ar' => 'أ', 'title_en' => 'A'])->id,
    ])],
    'service categories' => ['/api/dashboard/service-categories/search?query=', fn (string $text) => ServiceCategory::forceCreate(TITLED + ['title_ar' => $text, 'title_en' => 'A'])],
    'keywords' => ['/api/keywords?query=', fn (string $text) => Keyword::create(['title' => $text])],
    'offers (admin)' => ['/api/dashboard/offers?query=', fn (string $text) => offerFor(Organization::factory()->create(), ['title' => $text])],
    'offers (public)' => ['/api/offers?query=', fn (string $text) => offerFor(Organization::factory()->create(['active' => true]), ['title' => $text])],
    'coupons' => ['/api/dashboard/coupons?query=', fn (string $text) => searchedCoupon($text)],
    'active coupons' => ['/api/dashboard/coupons/active?query=', fn (string $text) => searchedCoupon($text)],
    'service pages' => ['/api/dashboard/service-pages?search=', fn (string $text) => searchedServicePage($text)],
    'service forms' => ['/api/dashboard/service-forms?search=', fn (string $text) => ServiceForm::create([
        'service_page_id' => searchedServicePage(uniqid())->id, 'name_ar' => $text, 'name_en' => 'Form',
    ])],
]);

function searchedCoupon(string $title): Coupon
{
    return Coupon::create([
        'title' => $title, 'description' => 'Text', 'code' => uniqid(), 'type' => 'general', 'benefit_type' => 'fixed', 'discount_value' => 5,
        'status' => 'active', 'category_id' => Category::forceCreate(TITLED + ['title_ar' => 'أ', 'title_en' => 'A'])->id,
    ]);
}

function searchedServicePage(string $slug): ServicePage
{
    return ServicePage::forceCreate([
        'slug' => $slug, 'order' => 1, 'status' => 'active', 'type' => 'one_time', 'payment_type' => 'direct', 'price' => 1, 'price_before_discount' => 1,
    ]);
}

/** The ids a search returns; a search with no result may answer 404. */
function foundIds(string $uri, string $term): array
{
    $response = actingAsAccount(User::factory()->create(['role' => 'admin', 'name' => 'Admin']))->getJson($uri.urlencode($term));
    expect($response->status())->toBeIn([200, 404]);

    return collect($response->json('data'))->pluck('id')->all();
}

it('finds a word with a hamza letter or tashkeel, however it is typed', function (string $uri, Closure $save) {
    $plain = $save('بطاقة عائلة')->id;
    $marked = $save('عَائِلَةٌ كَبِيرَةٌ')->id;
    $save('شيء آخر');

    foreach (['عائلة', 'عايله', 'عَائِلَة'] as $term) {
        expect(foundIds($uri, $term))->toEqualCanonicalizing([$plain, $marked]);
    }
})->with('searches');

it('looks for % and _ as they are', function (string $uri, Closure $save) {
    $percent = $save('xx50% off')->id;
    $underscore = $save('xx50_off')->id;
    $save('xx50 riyals off');

    expect(foundIds($uri, 'xx50%'))->toBe([$percent])
        ->and(foundIds($uri, 'xx50_'))->toBe([$underscore])
        ->and(foundIds($uri, '%%%'))->toBe([]);
})->with('searches');

it('looks for _ as it is in a newsletter email', function () {
    $member = Member::forceCreate(['email' => 'a_b@example.com'])->id;
    Member::forceCreate(['email' => 'axb@example.com']);

    expect(foundIds('/api/dashboard/members?query=', 'a_b'))->toBe([$member]);
});

it('changes every letter and mark the same way in PHP and in SQL', function (string $character) {
    $text = 'س'.$character.'ص';
    $inSql = DB::selectOne('SELECT '.TextNormalizer::sqlNormalizeColumn('t.word').' AS word FROM (SELECT ? AS word) t', [$text])->word;

    expect($inSql)->toBe(TextNormalizer::normalizeArabic($text))->not->toBe($text);
})->with(fn () => [...array_keys(TextNormalizer::LETTERS), ...TextNormalizer::MARKS]);

it('searches an article too long for a regular expression', function () {
    $article = Article::forceCreate([
        'title_ar' => 'مقال', 'title_en' => 'Article', 'content_ar' => str_repeat('مَقَالٌ طَوِيلٌ عَنِ الصِّحَّةِ ', 5000).'عَائِلَة', 'content_en' => 'Text',
        'status' => 'published', 'author_id' => User::factory()->create()->id,
        'category_id' => ArticleCategory::forceCreate(TITLED + ['title_ar' => 'أ', 'title_en' => 'A'])->id,
    ]);

    expect(foundIds('/api/articles/search?search_content=', 'عائلة'))->toBe([$article->id]);
});
