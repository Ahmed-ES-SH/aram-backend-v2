<?php

use App\Models\ServiceCategory;
use App\Models\ServiceForm;
use App\Models\ServiceFormField;
use App\Models\ServiceFormSubmission;
use App\Models\ServiceOrder;
use App\Models\ServicePage;
use App\Models\ServiceTrackingFile;
use App\Models\User;
use App\Services\Billing\PendingOrderFileStore;
use App\Services\Billing\ProcessServiceDealPayment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/*
 * Regression tests for the Services bugs in docs/INTEGRATION_BUGS_PLAN.md: service pages and their
 * forms, orders and trackings.
 */

function pageAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

/**
 * @return array<string, mixed> a complete body for creating a service page
 */
function newPageBody(array $overrides = []): array
{
    $category = ServiceCategory::forceCreate(['title_en' => 'Design', 'title_ar' => 'تصميم', 'bg_color' => '#fff', 'icon_name' => 'pen', 'image' => 'x.png']);
    $hero = collect(['badge', 'title', 'subtitle', 'description'])
        ->flatMap(fn (string $field) => ["{$field}_ar" => 'نص', "{$field}_en" => 'Text'])->all();

    return $overrides + [
        'slug' => 'new-page', 'price' => 50, 'price_before_discount' => 60, 'type' => 'one_time', 'payment_type' => 'direct',
        'status' => 'active', 'order' => 7, 'category_id' => $category->id, 'hero_section' => json_encode($hero),
        'hero_image' => UploadedFile::fake()->image('hero.jpg'),
    ];
}

function serviceImage(string $url, string $folder = 'images/service-pages'): string
{
    return public_path($folder.'/'.basename($url));
}

it('creates a service page with its hero images and deletes them with it (SVC-8)', function () {
    $id = pageAdmin()->post('/api/dashboard/service-pages', newPageBody(['hero_background_image' => UploadedFile::fake()->image('back.png')]))
        ->assertCreated()->json('data.id');
    $hero = ServicePage::findOrFail($id)->heroSection;
    $files = [serviceImage($hero->hero_image), serviceImage($hero->background_image)];
    expect($files[0])->toBeFile()->and($files[1])->toBeFile();

    pageAdmin()->deleteJson("/api/dashboard/service-pages/{$id}")->assertOk();

    expect(array_filter($files, 'file_exists'))->toBe([]);
});

it('replaces the hero image without the rest of the section (SVC-8)', function () {
    $id = pageAdmin()->post('/api/dashboard/service-pages', newPageBody())->assertCreated()->json('data.id');
    $old = serviceImage(ServicePage::findOrFail($id)->heroSection->hero_image);

    pageAdmin()->post("/api/dashboard/service-pages/{$id}", ['_method' => 'PUT', 'hero_image' => UploadedFile::fake()->image('new.jpg')])
        ->assertOk();

    $new = serviceImage(ServicePage::findOrFail($id)->heroSection->hero_image);
    expect($new)->toBeFile()->and($new)->not->toBe($old)->and(file_exists($old))->toBeFalse();
    File::delete($new);
});

it('answers 422 for a service page that cannot be saved (SVC-8)', function (array $wrong) {
    pageAdmin()->post('/api/dashboard/service-pages', $wrong + newPageBody(), ['Accept' => 'application/json'])->assertStatus(422);

    expect(ServicePage::count())->toBe(0);
})->with([
    'hero image is not an image' => [['hero_image' => 'hero.jpg']],
    'no hero section' => [['hero_section' => null]],
    'unknown category' => [['category_id' => 999]],
    'gallery file is not an image' => [['gallery_images_files' => ['notes.txt']]],
]);

it('refuses to delete a service page that has orders (SVC-15)', function () {
    $order = orderWithTracking(User::factory()->create());

    pageAdmin()->deleteJson("/api/dashboard/service-pages/{$order->service_page_id}")->assertStatus(409);

    expect(ServiceOrder::count())->toBe(1);
});

it('answers 404 for a service page or category that does not exist (SVC-7)', function (string $method, string $uri) {
    pageAdmin()->json($method, $uri)->assertNotFound();
})->with([
    ['GET', '/api/dashboard/service-pages/999'],
    ['PUT', '/api/dashboard/service-pages/999'],
    ['DELETE', '/api/dashboard/service-pages/999'],
    ['PUT', '/api/dashboard/service-categories/999'],
    ['DELETE', '/api/dashboard/service-categories/999'],
]);

it('shows an order whose page has no gallery image (SVC-4)', function () {
    $owner = User::factory()->create();
    $order = orderWithTracking($owner);
    $order->service->galleryImages()->delete();

    actingAsAccount($owner)->getJson("/api/service-orders/{$order->id}")->assertOk()->assertJsonPath('data.service.image', null);
});

it('shows the order of a tracking (SVC-5)', function () {
    $owner = User::factory()->create();
    $order = orderWithTracking($owner);

    actingAsAccount($owner)->getJson('/api/service-trackings/mine')->assertOk()->assertJsonPath('data.data.0.order.id', $order->id);
});

it('takes an order only for a published page that is priced per order (SVC-11)', function (array $page, int $status) {
    $service = servicePage();
    $service->update($page);

    actingAsAccount(User::factory()->create())->postJson('/api/service-orders', [
        'service_id' => $service->id, 'metadata' => ['slug' => 'logo-design', 'metadata' => ['items' => ['size' => 'A4']]],
    ])->assertStatus($status);

    expect(ServiceOrder::first()?->metadata)->toBe($status === 201 ? ['items' => ['size' => 'A4']] : null);
})->with([
    'priced per order' => [[], 201],
    'not published' => [['status' => 'inactive'], 422],
    'paid at checkout' => [['payment_type' => 'direct'], 422],
]);

it('saves answers sent without a wrapper instead of answering 500 (SVC-11)', function () {
    actingAsAccount(User::factory()->create())
        ->postJson('/api/service-orders', ['service_id' => servicePage()->id, 'metadata' => ['size' => 'A4']])
        ->assertCreated();

    expect(ServiceOrder::sole()->metadata)->toBe(['size' => 'A4']);
});

it('filters and sorts the admin order list by known values only (SVC-13)', function () {
    $order = orderWithTracking(User::factory()->create());
    ServiceOrder::forceCreate(['is_deal' => true] + $order->only(['service_page_id', 'user_id', 'user_type', 'status', 'payment_status']));

    pageAdmin()->getJson('/api/dashboard/service-orders?order_type=0')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $order->id);
    pageAdmin()->getJson('/api/dashboard/service-orders?sort_by=secret')->assertStatus(422);
    pageAdmin()->getJson('/api/dashboard/service-orders?sort_order=up')->assertStatus(422);
});

it('publishes the files of an order once its deal is paid (SVC-14)', function () {
    $owner = User::factory()->create();
    $order = orderWithTracking($owner);
    $order->update(['is_deal' => true, 'price_after_deal' => 40]);
    $tracking = $order->tracking()->sole();
    app(PendingOrderFileStore::class)->storeOne(UploadedFile::fake()->create('brief.pdf', 5, 'application/pdf'), $order->id);
    App\Models\ProvisionalData::forceCreate([
        'uniqueId' => 'deal-1', 'payment_id' => 'deal', 'expire_at' => now()->addHour(), 'service_order_id' => $order->id,
        'metadata' => json_encode(['items' => ['id' => $order->service_page_id]]),
    ]);

    app(ProcessServiceDealPayment::class)
        ->processServiceDealPayment(['invoice_number' => $tracking->invoice->invoice_number, 'provisionalData_id' => 'deal-1']);

    $file = ServiceTrackingFile::sole();
    expect($file->service_tracking_id)->toBe($tracking->id)
        ->and($path = public_path('uploads/service-tracking/'.basename($file->path)))->toBeFile();
    File::delete($path);
});

it('saves the files an admin sends with a new tracking (SVC-15)', function () {
    $owner = User::factory()->create();
    pageAdmin()->post('/api/dashboard/service-trackings', [
        'service_id' => servicePage()->id, 'user_id' => $owner->id, 'user_type' => 'user',
        'files' => [UploadedFile::fake()->create('brief.pdf', 5, 'application/pdf')],
    ])->assertCreated()->assertJsonPath('data.files.0.original_name', 'brief.pdf');

    File::delete(public_path('uploads/service-tracking/'.basename(ServiceTrackingFile::sole()->path)));
});

it('checks a field key within its own form (SVC-9, SVC-10)', function () {
    $page = servicePage();
    [$form, $other] = [
        ServiceForm::create(['service_page_id' => $page->id, 'name_ar' => 'أ', 'name_en' => 'A']),
        ServiceForm::create(['service_page_id' => $page->id, 'name_ar' => 'ب', 'name_en' => 'B']),
    ];
    $field = ['field_type' => 'short_text', 'label_ar' => 'حقل', 'label_en' => 'Field'];
    ServiceFormField::create($field + ['service_form_id' => $form->id, 'field_key' => 'size']);
    $color = ServiceFormField::create($field + ['service_form_id' => $other->id, 'field_key' => 'color']);

    pageAdmin()->postJson("/api/dashboard/service-forms/{$form->id}/fields", $field + ['field_key' => 'size'])->assertStatus(422);
    pageAdmin()->putJson("/api/dashboard/service-form-fields/{$color->id}", ['field_key' => 'size'])->assertOk();
    ServiceFormField::create($field + ['service_form_id' => $other->id, 'field_key' => 'color']);
    pageAdmin()->putJson("/api/dashboard/service-form-fields/{$color->id}", ['field_key' => 'color'])->assertStatus(422);
});

it('shows the first active form on the public page, or none (SVC-12)', function (bool $hasActive) {
    $page = servicePage();
    ServiceForm::create(['service_page_id' => $page->id, 'name_ar' => 'قديم', 'name_en' => 'Old', 'is_active' => false]);
    if ($hasActive) {
        ServiceForm::create(['service_page_id' => $page->id, 'name_ar' => 'جديد', 'name_en' => 'New', 'is_active' => true]);
    }

    $this->getJson("/api/service-pages/{$page->id}")->assertOk()->assertJsonPath('data.form.title', $hasActive ? 'New' : null);
})->with([true, false]);

it('shows the service page of a submission and counts forms within the filter (SVC-6, SVC-15)', function () {
    $page = servicePage();
    $user = User::factory()->create();
    foreach (['A', 'B'] as $name) {
        $form = ServiceForm::create(['service_page_id' => $page->id, 'name_ar' => $name, 'name_en' => $name]);
        ServiceFormSubmission::create(['service_form_id' => $form->id, 'user_id' => $user->id, 'user_type' => 'user', 'status' => 'pending']);
    }

    actingAsAccount($user)->getJson('/api/form-submissions/mine')->assertOk()->assertJsonPath('data.0.form.service_page.slug', $page->slug);
    pageAdmin()->getJson("/api/dashboard/form-submissions/statistics?service_form_id={$form->id}")
        ->assertOk()->assertJsonCount(1, 'data.by_form')->assertJsonPath('data.by_form.0.service_form_id', $form->id);
});

it('answers a contact message with the saved message (SVC-15)', function () {
    $this->postJson('/api/service-messages', [
        'name' => 'Sara', 'email' => 'sara@example.com', 'phone' => '1', 'message' => 'Hello', 'service_page_id' => servicePage()->id,
    ])->assertCreated()->assertJsonPath('data.message', 'Hello')->assertJsonPath('data.status', 'pending');
});
