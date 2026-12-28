<?php

use App\Models\ServiceCategory;
use App\Models\ServicePage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/*
 * Which texts the problem, solution and CTA sections of a service page need, on create and update.
 */

function sectionAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

/** All texts a new section needs. */
function sectionTexts(string $section): array
{
    $names = [
        'problem_section' => ['title', 'subtitle'],
        'solution_section' => ['title', 'subtitle', 'cta_text'],
        'cta_section' => ['testimonial_title', 'cta_title', 'cta_subtitle'],
    ][$section];

    return collect($names)->crossJoin(['ar', 'en'])->mapWithKeys(fn (array $pair) => [implode('_', $pair) => 'Text'])->all();
}

function createPageWith(array $sections): Illuminate\Testing\TestResponse
{
    $category = ServiceCategory::forceCreate(['title_en' => 'Design', 'title_ar' => 'تصميم', 'bg_color' => '#fff', 'icon_name' => 'pen', 'image' => 'x.png']);
    $hero = collect(['badge', 'title', 'subtitle', 'description'])->crossJoin(['ar', 'en'])->mapWithKeys(fn (array $pair) => [implode('_', $pair) => 'Text'])->all();

    $response = sectionAdmin()->post('/api/dashboard/service-pages', [
        'slug' => uniqid(), 'price' => 50, 'price_before_discount' => 60, 'type' => 'one_time', 'payment_type' => 'direct', 'status' => 'active', 'order' => 7,
        'category_id' => $category->id, 'hero_section' => json_encode($hero), 'hero_image' => UploadedFile::fake()->image('hero.jpg'),
        ...array_map(json_encode(...), $sections),
    ], ['Accept' => 'application/json']);
    File::delete(public_path((string) parse_url((string) $response->json('data.hero_section.hero_image'), PHP_URL_PATH)));

    return $response;
}

dataset('text sections', [
    'problem' => ['problem_section', 'problemSection'],
    'solution' => ['solution_section', 'solutionSection'],
    'cta' => ['cta_section', 'ctaSection'],
]);

it('needs every text of a section a new page brings', function (string $section, string $relation) {
    foreach (array_keys(sectionTexts($section)) as $text) {
        createPageWith([$section => Arr::except(sectionTexts($section), $text)])->assertJsonValidationErrorFor("{$section}.{$text}");
        createPageWith([$section => [...sectionTexts($section), $text => null]])->assertJsonValidationErrorFor("{$section}.{$text}");
    }

    createPageWith([$section => sectionTexts($section)])->assertCreated();
    expect(ServicePage::sole()->{$relation})->not->toBeNull();
})->with('text sections');

it('adds no section for an empty one', function (string $section, string $relation) {
    $blank = array_map(fn () => '', sectionTexts($section));

    foreach ([[], $blank] as $empty) {
        createPageWith([$section => $empty])->assertCreated();
        expect(ServicePage::sole()->{$relation})->toBeNull();
        ServicePage::query()->delete();
    }
})->with('text sections');

it('needs every text when an update adds the section, and any of them later', function (string $section, string $relation) {
    $page = servicePage();
    $uri = "/api/dashboard/service-pages/{$page->id}";
    $text = array_key_first(sectionTexts($section));

    sectionAdmin()->putJson($uri, [$section => Arr::except(sectionTexts($section), $text)])->assertJsonValidationErrorFor("{$section}.{$text}");
    sectionAdmin()->putJson($uri, [$section => sectionTexts($section)])->assertOk();
    sectionAdmin()->putJson($uri, [$section => [$text => 'New']])->assertOk();
    sectionAdmin()->putJson($uri, [$section => [$text => null]])->assertJsonValidationErrorFor("{$section}.{$text}");

    expect($page->fresh()->{$relation}->only(array_keys(sectionTexts($section))))->toBe([...sectionTexts($section), $text => 'New']);
})->with('text sections');

it('saves the items of a new problem section, and refuses one without its texts', function () {
    $item = ['icon' => 'clock', 'title_ar' => 'أ', 'title_en' => 'A', 'description_ar' => 'أ', 'description_en' => 'A'];

    createPageWith(['problem_section' => [...sectionTexts('problem_section'), 'items' => [Arr::except($item, 'title_en')]]])->assertJsonValidationErrorFor('problem_section.items.0.title_en');
    createPageWith(['problem_section' => [...sectionTexts('problem_section'), 'items' => [$item, $item]]])->assertCreated();

    expect(ServicePage::sole()->problemSection->items()->pluck('order')->all())->toBe([0, 1]);
});

it('ignores a preview image of the solution section, which has none', function () {
    createPageWith(['solution_section' => [...sectionTexts('solution_section'), 'preview_image' => 'https://example.test/x.png']])->assertCreated();
});

it('clears the WhatsApp number only when null is sent', function () {
    $page = servicePage();
    $page->update(['whatsapp_number' => '+96891234567']);
    $save = fn (array $body) => tap($page)->refresh() && sectionAdmin()->putJson("/api/dashboard/service-pages/{$page->id}", $body)->assertOk();

    $save(['price' => 5]);
    expect($page->fresh()->whatsapp_number)->toBe('+96891234567');

    $save(['whatsapp_number' => null]);
    expect($page->fresh()->whatsapp_number)->toBeNull();
});
