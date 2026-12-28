<?php

use App\Models\About;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\HomePage;
use App\Models\Member;
use App\Models\Organization;
use App\Models\SubCategory;
use App\Models\TermsCondition;
use App\Models\User;
use App\Models\VariableData;
use App\Models\WebsiteVideo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/*
 * What an admin can save in the website's editable content: which input is refused, what the
 * answers look like, and which files stay on disk.
 */

function editorAt(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']))->withHeaders(['Accept' => 'application/json']);
}

/**
 * Saves a file in a public folder, as an earlier upload would have, and returns its URL.
 */
function storedFile(string $folder, string $name = 'old-upload.png'): string
{
    File::ensureDirectoryExists(public_path($folder));
    File::put(public_path("{$folder}/{$name}"), 'old');

    return url("{$folder}/{$name}");
}

function fileOf(string $url): string
{
    return public_path(ltrim((string) parse_url($url, PHP_URL_PATH), '/'));
}

function categoryWithImage(string $image = 'x.png'): Category
{
    return Category::create(['title_en' => 'Health', 'title_ar' => 'صحة', 'image' => $image, 'bg_color' => '#fff', 'icon_name' => 'i', 'is_active' => true]);
}

function subCategoryOf(Category $parent, string $image = 'x.png', string $title = 'Dentists'): SubCategory
{
    return SubCategory::create(['title_en' => $title, 'title_ar' => $title, 'image' => $image, 'bg_color' => '#fff', 'icon_name' => 'i', 'parent_id' => $parent->id, 'is_active' => true]);
}

it('answers 404 for a home section that does not exist, and creates none', function () {
    editorAt()->putJson('/api/dashboard/home-sections/99', ['column_1' => 'text'])->assertNotFound();

    expect(HomePage::count())->toBe(0);
});

it('refuses home section input that cannot be saved', function (array $input, string $field) {
    $section = HomePage::create(['column_1' => 'before']);

    editorAt()->putJson("/api/dashboard/home-sections/{$section->id}", $input)->assertJsonValidationErrorFor($field);
    expect($section->fresh()->column_1)->toBe('before');
})->with([
    'an unknown hero mode' => [['column_30' => 'carousel'], 'column_30'],
    'an empty hero mode' => [['column_30' => null], 'column_30'],
    'a video that is not text or a file' => [['video' => ['a']], 'video'],
]);

it('refuses a home section video file that is not a video', function () {
    $section = HomePage::create(['column_1' => 'before']);

    editorAt()->post("/api/dashboard/home-sections/{$section->id}", [
        '_method' => 'PUT', 'video' => UploadedFile::fake()->create('page.html', 1, 'text/html'),
    ])->assertJsonValidationErrorFor('video');
});

it('answers a home section update decoded, as the public read does', function () {
    $section = HomePage::create(['column_1' => 'before']);
    $title = ['en' => 'Welcome', 'ar' => 'أهلا'];

    editorAt()->putJson("/api/dashboard/home-sections/{$section->id}", ['column_1' => json_encode($title), 'column_2' => $title, 'video' => 'https://example.test/v'])
        ->assertOk()
        ->assertJsonPath('data.column_1', $title)
        ->assertJsonPath('data.column_2', $title)
        ->assertJsonPath('data.video', 'https://example.test/v');
    $this->getJson("/api/home-sections/{$section->id}")->assertJsonPath('data.column_1', $title)->assertJsonPath('data.column_2', $title);
});

it('saves no variable data file when one of them is refused', function () {
    $data = VariableData::create(['column_1' => 'before']);
    $folder = public_path('images/variablesData');
    $filesBefore = File::isDirectory($folder) ? File::files($folder) : [];

    editorAt()->post('/api/dashboard/variable-data', [
        '_method' => 'PUT', 'id' => $data->id,
        'column_1' => UploadedFile::fake()->image('good.png'),
        'column_2' => UploadedFile::fake()->create('page.html', 1, 'text/html'),
    ])->assertUnprocessable()->assertJsonValidationErrorFor('column_2')->assertJsonMissingValidationErrors('column_1');

    expect($data->fresh()->column_1)->toBe('before')
        ->and(File::isDirectory($folder) ? File::files($folder) : [])->toHaveCount(count($filesBefore));
});

it('replaces a variable data image, deletes the old file and answers decoded columns', function () {
    $old = storedFile('images/variablesData');
    $data = VariableData::create(['column_1' => $old, 'column_3' => 'kept']);

    $saved = editorAt()->post('/api/dashboard/variable-data', [
        '_method' => 'PUT', 'id' => $data->id,
        'column_1' => UploadedFile::fake()->image('new.png'), 'column_2' => json_encode(['en' => 'Cards']),
    ])->assertOk()->json('data');

    $newFileExists = File::exists(fileOf($saved['column_1']));
    File::delete(fileOf($saved['column_1']));
    expect($newFileExists)->toBeTrue()
        ->and(File::exists(fileOf($old)))->toBeFalse()
        ->and(array_keys($saved))->toBe(['column_1', 'column_2'])
        ->and($saved['column_2'])->toBe(['en' => 'Cards'])
        ->and($data->fresh()->column_3)->toBe('kept');
});

it('deletes the old image when a video replaces it in variable data', function () {
    $old = storedFile('images/variablesData');
    $data = VariableData::create(['column_1' => $old]);

    $url = editorAt()->post('/api/dashboard/variable-data', [
        '_method' => 'PUT', 'id' => $data->id, 'column_1' => UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4'),
    ])->assertOk()->json('data.column_1');

    File::delete(fileOf($url));
    expect($url)->toContain('/videos/variablesData/')->and(File::exists(fileOf($old)))->toBeFalse();
});

it('caps how many variable data columns a visitor can ask for', function () {
    $data = VariableData::create(['column_1' => 'a', 'column_30' => 'z']);

    $this->getJson("/api/variable-data?id={$data->id}&limit=101")->assertJsonValidationErrorFor('limit');
    $this->getJson("/api/variable-data?id={$data->id}&limit=100")->assertOk()->assertJsonPath('data', ['column_1' => 'a', 'column_30' => 'z']);
    $this->getJson("/api/variable-data?id={$data->id}&limit=1")->assertJsonPath('data', ['column_1' => 'a']);
});

it('refuses About files of the wrong type and ignores the current image link', function () {
    $about = About::forceCreate(['id' => 1, 'first_section_image' => 'https://example.test/a.png']);

    editorAt()->post('/api/dashboard/about', ['_method' => 'PUT', 'first_section_image' => UploadedFile::fake()->create('a.html', 1, 'text/html')])
        ->assertJsonValidationErrorFor('first_section_image');
    editorAt()->post('/api/dashboard/about', ['_method' => 'PUT', 'cooperation_pdf' => UploadedFile::fake()->create('a.html', 1, 'text/html')])
        ->assertJsonValidationErrorFor('cooperation_pdf');
    editorAt()->putJson('/api/dashboard/about', ['first_section_image' => 'https://other.test/b.png', 'address' => 'Muscat'])->assertOk();

    expect($about->fresh()->only('first_section_image', 'address'))->toBe(['first_section_image' => 'https://example.test/a.png', 'address' => 'Muscat']);
});

it('deletes the old About image when a new one is uploaded', function () {
    $old = storedFile('images/companydetailes');
    About::forceCreate(['id' => 1, 'second_section_image' => $old]);

    $url = editorAt()->post('/api/dashboard/about', ['_method' => 'PUT', 'second_section_image' => UploadedFile::fake()->image('new.png')])
        ->assertOk()->json('data.second_section_image');

    File::delete(fileOf($url));
    expect($url)->not->toBe($old)->and(File::exists(fileOf($old)))->toBeFalse();
});

it('takes only a link at the cooperation file route', function () {
    About::forceCreate(['id' => 1]);

    editorAt()->post('/api/dashboard/about/cooperation-file', ['_method' => 'PUT', 'cooperation_pdf' => UploadedFile::fake()->create('a.pdf', 1, 'application/pdf')])
        ->assertJsonValidationErrorFor('cooperation_pdf');
    editorAt()->putJson('/api/dashboard/about/cooperation-file', ['cooperation_pdf' => 'https://example.test/a.pdf'])
        ->assertOk()->assertJsonPath('data', 'https://example.test/a.pdf');
});

it('deletes the old image when a category gets a new one', function (string $uri, string $folder) {
    $old = storedFile($folder);
    $row = $uri === 'categories' ? categoryWithImage($old) : subCategoryOf(categoryWithImage(), $old);

    $url = editorAt()->post("/api/dashboard/{$uri}/{$row->id}", ['_method' => 'PUT', 'title_en' => 'New', 'image' => UploadedFile::fake()->image('new.png')])
        ->assertOk()->assertJsonPath('data.title_en', 'New')->json('data.image');

    File::delete(fileOf($url));
    expect($url)->not->toBe($old)->and(File::exists(fileOf($old)))->toBeFalse();
})->with([
    'category' => ['categories', 'images/categories'],
    'sub-category' => ['sub-categories', 'images/subcategories'],
]);

it('deletes the images of the sub-categories deleted with their category', function () {
    $category = categoryWithImage($categoryImage = storedFile('images/categories'));
    subCategoryOf($category, $first = storedFile('images/subcategories', 'old-first.png'));
    subCategoryOf($category, $second = storedFile('images/subcategories', 'old-second.png'));

    editorAt()->deleteJson("/api/dashboard/categories/{$category->id}")->assertOk();

    expect(SubCategory::count())->toBe(0)
        ->and(array_filter([$categoryImage, $first, $second], fn (string $url) => File::exists(fileOf($url))))->toBe([]);
});

it('creates a sub-category off unless told otherwise, and says so', function (array $input, int $isActive) {
    $parent = categoryWithImage();

    $created = editorAt()->post('/api/dashboard/sub-categories', $input + [
        'title_en' => 'Dentists', 'title_ar' => 'أسنان', 'bg_color' => '#ffffff', 'icon_name' => 'i',
        'parent_id' => $parent->id, 'image' => UploadedFile::fake()->image('s.png'),
    ])->assertCreated()->json('data');

    File::delete(fileOf($created['image']));
    expect((int) $created['is_active'])->toBe($isActive);
})->with([
    'left out' => [[], 0],
    'switched on' => [['is_active' => '1'], 1],
]);

it('answers a refused category and sub-category in the same shape', function (string $uri) {
    editorAt()->postJson("/api/dashboard/{$uri}", ['bg_color' => 'red'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.bg_color', fn (mixed $message) => is_string($message));
})->with(['categories', 'sub-categories']);

it('answers an empty search with a message in the language of the request', function (string $uri) {
    $english = editorAt()->getJson("/api/dashboard/{$uri}/search", ['Accept-Language' => 'en'])->assertUnprocessable()->json('errors.query.0');
    $arabic = editorAt()->getJson("/api/dashboard/{$uri}/search", ['Accept-Language' => 'ar'])->assertUnprocessable()->json('errors.query.0');

    expect($english)->toBeString()->and($arabic)->toBeString()->not->toBe($english);
})->with(['categories', 'sub-categories']);

it('refuses a website video it cannot save', function (array $input, string $field) {
    editorAt()->putJson('/api/dashboard/website-videos', $input)->assertJsonValidationErrorFor($field);

    expect(WebsiteVideo::count())->toBe(0);
})->with([
    'no id' => [['video_url' => 'https://example.test/v'], 'video_id'],
    'a new video with no file or link' => [['video_id' => 'main_page', 'aspect_ratio' => '4:3'], 'video_url'],
]);

it('keeps the link of an existing video when only another field is sent', function () {
    WebsiteVideo::create(['video_id' => 'main_page', 'video_url' => 'https://example.test/v']);

    editorAt()->putJson('/api/dashboard/website-videos', ['video_id' => 'main_page', 'aspect_ratio' => '4:3', 'video_url' => null, 'video_type' => null])
        ->assertOk()
        ->assertJsonPath('data.video_url', 'https://example.test/v')
        ->assertJsonPath('data.aspect_ratio', '4:3');
});

it('keeps the filters in the links to the next page', function () {
    $parent = categoryWithImage();
    foreach (range(1, 13) as $number) {
        subCategoryOf($parent, title: "Dentists {$number}");
    }
    foreach (range(1, 21) as $number) {
        Member::create(['email' => "m{$number}@example.com"]);
    }

    $subCategories = $this->getJson("/api/sub-categories/by-parent?parent_id={$parent->id}&query=Dent")->assertOk()->json('pagination.next_page_url');
    $members = editorAt()->getJson('/api/dashboard/members?query=example')->assertOk()->json('pagination.next_page_url');

    expect($subCategories)->toContain("parent_id={$parent->id}")->toContain('query=Dent')
        ->and($members)->toContain('query=example');
});

it('says a terms point was deleted, not a policy', function () {
    $point = TermsCondition::create(['content_en' => 'English', 'content_ar' => 'عربي']);

    editorAt()->deleteJson("/api/dashboard/user-terms/{$point->id}")->assertOk()->assertJsonPath('message', 'Terms point deleted successfully');
});

it('keeps the file of a website video saved again with its own link, and deletes a replaced one (CONT-102)', function (bool $sameLink) {
    $saved = storedFile('videos/website_videos', 'old-clip.mp4');
    WebsiteVideo::create(['video_id' => 'main_page', 'video_url' => $saved]);

    editorAt()->putJson('/api/dashboard/website-videos', [
        'video_id' => 'main_page', 'video_url' => $sameLink ? $saved : 'https://www.youtube.com/watch?v=abc',
    ])->assertOk();

    $isKept = File::exists(fileOf($saved));
    File::delete(fileOf($saved));
    expect($isKept)->toBe($sameLink);
})->with(['the same link' => true, 'another link' => false]);

it('deletes the file of an About image that is cleared, unless another field uses it (CONT-209)', function (bool $isShared) {
    $image = storedFile('images/companydetailes');
    About::forceCreate(['id' => 1, 'first_section_image' => $image, 'logo' => $isShared ? $image : null]);

    editorAt()->putJson('/api/dashboard/about', ['first_section_image' => null])->assertOk()->assertJsonPath('data.first_section_image', null);

    $isKept = File::exists(fileOf($image));
    File::delete(fileOf($image));
    expect($isKept)->toBe($isShared);
})->with(['used once' => false, 'also the logo' => true]);

it('refuses to delete a category that is the main one of an offer or a coupon (CONT-101)', function (Closure $use) {
    $category = categoryWithImage($image = storedFile('images/categories'));
    $row = $use($category);

    editorAt()->deleteJson("/api/dashboard/categories/{$category->id}")->assertStatus(409);

    $isKept = File::exists(fileOf($image));
    File::delete(fileOf($image));
    expect($row->fresh())->not->toBeNull()->and($category->fresh())->not->toBeNull()->and($isKept)->toBeTrue();
})->with([
    'an offer' => [fn (Category $category) => offerFor(Organization::factory()->create(), ['category_id' => $category->id])],
    'a coupon' => [fn (Category $category) => Coupon::forceCreate([
        'code' => 'TEN', 'title' => 'Ten off', 'description' => 'd', 'type' => 'user', 'benefit_type' => 'percentage', 'discount_value' => 10,
        'status' => 'active', 'category_id' => $category->id,
    ])],
]);

it('deletes a category that only links organizations, and keeps them (CONT-101)', function () {
    $category = categoryWithImage();
    $organization = Organization::factory()->create();
    $category->organizations()->attach($organization);

    editorAt()->deleteJson("/api/dashboard/categories/{$category->id}")->assertOk();

    expect($category->fresh())->toBeNull()->and($organization->fresh())->not->toBeNull();
});

it('saves an uploaded video as a file, unless the admin says otherwise (CONT-206)', function (array $sent, array $saved) {
    WebsiteVideo::create(['video_id' => 'main_page', 'video_url' => 'https://www.youtube.com/watch?v=abc', 'video_type' => 'youtube', 'is_file' => false]);

    editorAt()->post('/api/dashboard/website-videos', $sent + [
        '_method' => 'PUT', 'video_id' => 'main_page', 'video' => UploadedFile::fake()->create('intro.mp4', 10, 'video/mp4'),
    ])->assertOk();

    $video = WebsiteVideo::sole();
    File::delete(fileOf($video->video_url));
    expect($video->video_type)->toBe($saved[0])->and((bool) $video->is_file)->toBe($saved[1]);
})->with([
    'nothing sent' => [[], ['file', true]],
    'a type sent' => [['video_type' => 'youtube', 'is_file' => '0'], ['youtube', false]],
]);
