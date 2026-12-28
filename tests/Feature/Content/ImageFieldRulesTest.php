<?php

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use App\Models\VariableData;
use App\Models\WebsiteVideo;
use App\Support\Helpers\UploadRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/*
 * What the upload fields accept. Regression tests for group 4 of docs/BUG_FIX_PLAN_2.md.
 */

function uploadAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

/** A real image of the given size; the padding does not change its type. */
function imageOf(string $name, int $kb): UploadedFile
{
    return UploadedFile::fake()->image($name)->size($kb);
}

it('takes a picture up to 5 MB in jpg, png or webp only (BLOG-201, USER-201, ORG-201, CONT-201)', function (string $uri, string $field, array $extra, string $file, int $kb, bool $accepted) {
    $response = uploadAdmin()->post($uri, [...$extra, $field => imageOf($file, $kb)], ['Accept' => 'application/json']);

    $errors = $response->assertUnprocessable()->json('errors');
    expect(array_key_exists($field, $errors))->toBe(! $accepted);
})->with([
    'article' => ['/api/dashboard/articles', 'image', []],
    'user' => ['/api/users', 'image', []],
    'site video cover' => ['/api/dashboard/website-videos', 'video_image', ['_method' => 'PUT']],
])->with([
    'at the limit' => ['photo.jpg', 5120, true],
    'over it' => ['photo.jpg', 5121, false],
    'a gif' => ['photo.gif', 10, false],
]);

it('takes an offer image over the old 2 MB limit (ORG-201)', function () {
    $organization = Organization::factory()->create();

    actingAsAccount($organization)->post('/api/offers', ['organization_id' => $organization->id, 'image' => imageOf('offer.jpg', 5120)], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonMissingPath('errors.image');
});

it('ignores an image sent back as text on update and still checks a new file (CONT-202)', function (Closure $route) {
    [$uri, $field, $saved] = $route();
    $send = fn (mixed $image) => uploadAdmin()->post($uri, ['_method' => 'PUT', $field => $image], ['Accept' => 'application/json']);

    $send('https://api.example.com/images/other.png')->assertOk();
    expect($saved())->toBe('https://api.example.com/images/saved.png');

    $send(imageOf('photo.gif', 10))->assertUnprocessable();
})->with([
    'offer' => function () {
        $offer = offerFor(Organization::factory()->create());
        $offer->forceFill(['image' => 'https://api.example.com/images/saved.png'])->save();

        return ["/api/dashboard/offers/{$offer->id}", 'image', fn () => $offer->refresh()->image];
    },
    'organization logo' => function () {
        $organization = Organization::factory()->create(['logo' => 'https://api.example.com/images/saved.png']);

        return ["/api/organizations/{$organization->id}", 'logo', fn () => $organization->refresh()->logo];
    },
    'user' => function () {
        $user = User::factory()->create(['image' => 'https://api.example.com/images/saved.png']);

        return ["/api/users/{$user->id}", 'image', fn () => $user->refresh()->image];
    },
    'article' => function () {
        $category = ArticleCategory::forceCreate(['title_en' => 'News', 'title_ar' => 'أخبار', 'image' => 'c.png', 'bg_color' => '#fff', 'icon_name' => 'news']);
        $article = Article::forceCreate([
            'title_en' => 'A', 'title_ar' => 'ا', 'content_en' => 'a', 'content_ar' => 'ا', 'status' => 'published',
            'category_id' => $category->id, 'author_id' => User::factory()->create()->id, 'image' => 'https://api.example.com/images/saved.png',
        ]);

        return ["/api/dashboard/articles/{$article->id}", 'image', fn () => $article->refresh()->image];
    },
    'category' => function () {
        $id = DB::table('categories')->insertGetId(['title_en' => 'Food', 'title_ar' => 'طعام', 'bg_color' => '#fff', 'icon_name' => 'food', 'image' => 'https://api.example.com/images/saved.png']);

        return ["/api/dashboard/categories/{$id}", 'image', fn () => DB::table('categories')->find($id)->image];
    },
]);

it('ignores a saved cover link when a site video is changed, not when it is added (CONT-202)', function (bool $exists, int $status) {
    if ($exists) {
        WebsiteVideo::create(['video_id' => 'intro', 'video_url' => 'https://youtu.be/x', 'video_type' => 'youtube']);
    }

    uploadAdmin()->putJson('/api/dashboard/website-videos', [
        'video_id' => 'intro', 'video_url' => 'https://youtu.be/x', 'video_type' => 'youtube', 'video_image' => 'https://api.example.com/images/a.png',
    ])->assertStatus($status);
})->with(['changed' => [true, 200], 'added' => [false, 422]]);

it('refuses a file that failed to upload instead of emptying its column (CONT-104)', function () {
    $block = VariableData::forceCreate(['column_1' => 'https://api.example.com/images/saved.png']);
    $failed = new UploadedFile(tempnam(sys_get_temp_dir(), 'up'), 'big.png', 'image/png', UPLOAD_ERR_INI_SIZE, true);

    uploadAdmin()->post('/api/dashboard/variable-data', ['_method' => 'PUT', 'id' => $block->id, 'column_1' => $failed], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrorFor('column_1');

    expect($block->refresh()->column_1)->toBe('https://api.example.com/images/saved.png');
});

it('saves a chat message and its attachment together, or neither (MSG-104)', function (bool $fails) {
    [$sender, $receiver] = User::factory()->count(2)->create();
    $conversation = chatBetween($sender, $receiver);
    $folder = public_path('attachments/messages');
    $filesBefore = File::exists($folder) ? File::files($folder) : [];
    if ($fails) {
        // The file is already in its folder when the row that names it is saved.
        Message::updating(fn () => throw new RuntimeException('The database went away.'));
    }

    $response = actingAsAccount($sender)->post('/api/messages', [
        'conversation_id' => $conversation->id, 'message' => 'see this', 'message_type' => 'text', 'attachment' => imageOf('scan.jpg', 10),
    ], ['Accept' => 'application/json']);

    $response->assertStatus($fails ? 500 : 201);
    expect(Message::count())->toBe($fails ? 0 : 1)
        ->and(count(File::files($folder)) - count($filesBefore))->toBe($fails ? 0 : 1);

    File::delete(public_path('attachments/messages/'.basename((string) Message::first()?->attachment)));
})->with(['stored' => [false], 'the row cannot be saved' => [true]]);

it('serves every folder of uploads as files that run nothing (MSG-106)', function () {
    preg_match_all('#\./public/(\w+):#', File::get(base_path('docker-compose.yml')), $mounted);
    preg_match_all('#location ~ \^/\(?([\w|]+)\)?/ \{\s+add_header X-Content-Type-Options "nosniff" always;\s+add_header Content-Security-Policy#', File::get(base_path('docker/nginx/aram.conf')), $protected);

    expect(array_diff(array_unique($mounted[1]), explode('|', implode('|', $protected[1]))))->toBe([]);
});

it('lets PHP take the largest file the API accepts, and no request that Nginx refuses (USER-101)', function () {
    $php = parse_ini_file(base_path('docker/php/uploads.ini'));
    preg_match('/client_max_body_size (\d+)m;/', File::get(base_path('docker/nginx/aram.conf')), $nginx);
    preg_match('/max:(\d+)/', UploadRules::video(), $largestKb);

    expect((int) $php['upload_max_filesize'] * 1024)->toBe((int) $largestKb[1])
        ->and($php['post_max_size'])->toBe($nginx[1].'M');
});
