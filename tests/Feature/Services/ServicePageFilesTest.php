<?php

use App\Models\ServiceForm;
use App\Models\ServicePage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/*
 * Regression tests for group 1 (data loss) of docs/BUG_FIX_PLAN_2.md: which rows and files a
 * service page keeps when an admin saves it.
 */

/** The two lists of a page whose items carry an image: request key, relation, image column, folder. */
dataset('items with an image', [
    'features' => ['solution_section.features', 'solutionSection.features', 'preview_image', 'images/service-pages/solutions'],
    'testimonials' => ['testimonials', 'testimonials', 'avatar', 'images/service-pages/avatars'],
]);

/** @return array<string, mixed> */
function itemBody(string $requestKey, array $overrides = []): array
{
    return $overrides + ($requestKey === 'testimonials'
        ? ['name_ar' => 'سالم', 'name_en' => 'Salim', 'text_ar' => 'سريع', 'text_en' => 'Fast', 'rating' => 5]
        : ['icon' => 'pen', 'color' => '#000', 'title_ar' => 'ميزة', 'title_en' => 'Feature', 'description_ar' => 'وصف', 'description_en' => 'Text']);
}

/** A page with two items, each with its own image file on disk. */
function pageWithTwoItems(string $relation, string $imageColumn, string $folder): ServicePage
{
    $page = servicePage();
    $solution = $page->solutionSection()->create([
        'title_ar' => 'حل', 'title_en' => 'Solution', 'subtitle_ar' => 'نص', 'subtitle_en' => 'Text', 'cta_text_ar' => 'ابدأ', 'cta_text_en' => 'Start',
    ]);

    foreach (['first', 'second'] as $order => $name) {
        $relation === 'testimonials'
            ? $page->testimonials()->create(itemBody('testimonials', [$imageColumn => imageOnDisk($folder, $name), 'order' => $order]))
            : $solution->features()->create(itemBody('features', [$imageColumn => imageOnDisk($folder, $name), 'order' => $order, 'feature_key' => $name]));
    }

    return $page->fresh();
}

function imageOnDisk(string $folder, string $name): string
{
    $file = $folder.'/'.$name.'_'.uniqid().'.png';
    File::ensureDirectoryExists(public_path($folder));
    File::put(public_path($file), 'image');

    return url($file);
}

function onDisk(string $url): string
{
    return public_path((string) parse_url($url, PHP_URL_PATH));
}

function savePage(ServicePage $page, array $body): Illuminate\Testing\TestResponse
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->post("/api/dashboard/service-pages/{$page->id}", ['_method' => 'PUT'] + $body, ['Accept' => 'application/json']);
}

afterEach(function () {
    // Only what these tests wrote: every name ends in a uniqid.
    foreach ($this->files ?? [] as $file) {
        File::delete($file);
    }
});

it('keeps the rows and images of items sent back with their id (SVC-101)', function (string $key, string $relation, string $column, string $folder) {
    $page = pageWithTwoItems($relation, $column, $folder);
    $items = data_get($page, $relation);
    $this->files = $items->pluck($column)->map(onDisk(...))->all();

    savePage($page, Arr::undot([$key => [
        itemBody($key, ['id' => $items[0]->id]),
        itemBody($key, ['id' => $items[1]->id, $column => $items[1]->{$column}]),
    ]]))->assertOk();

    expect(data_get($page->fresh(), $relation)->pluck($column, 'id')->all())->toBe($items->pluck($column, 'id')->all())
        ->and($this->files[0])->toBeFile()
        ->and($this->files[1])->toBeFile();
})->with('items with an image');

it('keeps an image whose item comes back without its id, and deletes the image of an item left out (SVC-101)', function (string $key, string $relation, string $column, string $folder) {
    $page = pageWithTwoItems($relation, $column, $folder);
    $items = data_get($page, $relation);
    $this->files = $items->pluck($column)->map(onDisk(...))->all();

    savePage($page, Arr::undot([$key => [itemBody($key, [$column => $items[0]->{$column}])]]))->assertOk();

    expect(data_get($page->fresh(), $relation)->pluck($column)->all())->toBe([$items[0]->{$column}])
        ->and($this->files[0])->toBeFile()
        ->and(file_exists($this->files[1]))->toBeFalse();
})->with('items with an image');

it('creates an item that has a temporary id, and replaces the image of one sent with a file (SVC-101)', function (string $key, string $relation, string $column, string $folder) {
    $page = pageWithTwoItems($relation, $column, $folder);
    $items = data_get($page, $relation);
    $this->files = $items->pluck($column)->map(onDisk(...))->all();

    savePage($page, Arr::undot([$key => [
        itemBody($key, ['id' => $items[0]->id, $column => UploadedFile::fake()->image('new.png')]),
        itemBody($key, ['id' => $items[1]->id]),
        itemBody($key, ['id' => 'new-1']),
    ]]))->assertOk();

    $saved = data_get($page->fresh(), $relation);
    $this->files[] = $newImage = onDisk($saved->firstWhere('id', $items[0]->id)->{$column});
    expect($saved)->toHaveCount(3)
        ->and($newImage)->toBeFile()
        ->and(file_exists($this->files[0]))->toBeFalse()
        ->and($this->files[1])->toBeFile();
})->with('items with an image');

it('refuses an item image that is not an image (SVC-114)', function (string $key, string $relation, string $column, string $folder) {
    $page = pageWithTwoItems($relation, $column, $folder);
    $this->files = data_get($page, $relation)->pluck($column)->map(onDisk(...))->all();

    savePage($page, Arr::undot([$key => [itemBody($key, [$column => UploadedFile::fake()->create('page.html', 1, 'text/html')])]]))
        ->assertJsonValidationErrorFor("{$key}.0.{$column}");
})->with('items with an image');

it('saves the key of a feature, and keeps it when it is left out (SVC-102)', function () {
    $page = pageWithTwoItems('solutionSection.features', 'preview_image', 'images/service-pages/solutions');
    $features = $page->solutionSection->features;
    $this->files = $features->pluck('preview_image')->map(onDisk(...))->all();

    savePage($page, ['solution_section' => ['features' => [
        itemBody('features', ['id' => $features[0]->id, 'feature_key' => 'brand-kit']),
        itemBody('features', ['id' => $features[1]->id]),
    ]]])->assertOk();

    expect($page->fresh()->solutionSection->features->pluck('feature_key', 'id')->all())
        ->toBe([$features[0]->id => 'brand-kit', $features[1]->id => 'second']);
});

it('leaves the gallery of another page alone (SVC-202)', function (string $field) {
    $edited = servicePage();
    $edited->update(['slug' => 'edited-page']);
    $other = servicePage()->galleryImages()->sole();
    $other->update(['path' => imageOnDisk('images/service-pages/gallery', 'other')]);
    $this->files = [onDisk($other->path)];

    savePage($edited, [$field => [['id' => $other->id, 'path' => $other->path, 'alt_en' => 'Changed']]])->assertOk();

    expect($other->fresh()?->alt_en)->toBe('Logo')->and($this->files[0])->toBeFile();
})->with(['deleted_images', 'gallery_images']);

it('deletes a gallery image with its file, and keeps the others (SVC-202)', function () {
    $page = servicePage();
    $kept = $page->galleryImages()->sole();
    $kept->update(['path' => imageOnDisk('images/service-pages/gallery', 'kept')]);
    $deleted = $page->galleryImages()->create(['path' => imageOnDisk('images/service-pages/gallery', 'deleted'), 'alt_ar' => 'ص', 'alt_en' => 'B']);
    $this->files = [onDisk($kept->path), onDisk($deleted->path)];

    savePage($page, ['deleted_images' => [['id' => $deleted->id]]])->assertOk();

    expect($page->galleryImages()->pluck('id')->all())->toBe([$kept->id])
        ->and($this->files[0])->toBeFile()
        ->and(file_exists($this->files[1]))->toBeFalse();
});

it('keeps every file when the save fails (SVC-101)', function () {
    $page = pageWithTwoItems('testimonials', 'avatar', 'images/service-pages/avatars');
    $this->files = $page->testimonials->pluck('avatar')->map(onDisk(...))->all();

    // The form is saved after the testimonials.
    ServiceForm::creating(fn () => throw new RuntimeException('The save stops here.'));
    savePage($page, ['testimonials' => [], 'form' => ['title' => ['en' => 'Brief']]])->assertServerError();

    expect($page->fresh()->testimonials)->toHaveCount(2)
        ->and($this->files[0])->toBeFile()
        ->and($this->files[1])->toBeFile();
});

it('lists a row whose uploaded file is missing, and no link or frontend file', function () {
    $page = servicePage();
    $image = $page->galleryImages()->sole();
    $image->update(['path' => url('images/service-pages/gallery/gone.png')]);
    $page->galleryImages()->create(['path' => '/services/main-image.png', 'alt_ar' => 'ص', 'alt_en' => 'Asset']);

    $this->artisan('uploads:report-missing')
        ->expectsTable(['Row', 'Id', 'Column', 'URL'], [['ServicePageGalleryImage', $image->id, 'path', $image->path]])
        ->assertSuccessful();
});
