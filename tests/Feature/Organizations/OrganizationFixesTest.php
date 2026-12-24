<?php

use App\Models\Category;
use App\Models\Organization;
use App\Models\OrganizationPrivacyPolicy;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/*
 * Bugs found while cleaning up the Organizations domain, each with the request that showed it.
 */

function organizationCategory(string $title): Category
{
    return Category::create(['title_en' => $title, 'title_ar' => $title, 'bg_color' => '#ffffff', 'icon_name' => 'icon', 'image' => 'image.png']);
}

it('lists the categories of the organization in the address', function () {
    [$first, $second] = Organization::factory()->count(2)->create();
    $first->categories()->attach(organizationCategory('First')->id);
    $second->categories()->attach(organizationCategory('Second')->id);

    $this->getJson("/api/categories-for-org/{$first->id}")->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title_en', 'First');
    $this->getJson("/api/categories-for-org/{$second->id}")->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title_en', 'Second');
});

it('answers 200 when an organization checks its correct password', function () {
    $organization = Organization::factory()->create();

    actingAsAccount($organization)->postJson("/api/organizations/{$organization->id}/password-check", ['password' => 'password'])
        ->assertOk();
});

it('answers an empty organizations table with an empty list', function () {
    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson('/api/dashboard/organizations-table')
        ->assertOk()->assertJsonPath('data', []);
});

it('filters organization locations by category', function () {
    $organization = Organization::factory()->create(['status' => 'published']);
    Organization::factory()->create(['status' => 'published']);
    $category = organizationCategory('Dental');
    $organization->categories()->attach($category->id);

    $this->getJson("/api/organizations/locations?category_id={$category->id}")->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $organization->id);
});

it('refuses a time slot length outside 5 to 240 minutes', function (string $path) {
    $organization = Organization::factory()->create();

    $this->getJson("/api/organizations/{$organization->id}/{$path}?interval=0")->assertUnprocessable();
    $this->getJson("/api/organizations/{$organization->id}/{$path}?interval=30")->assertOk();
})->with(['available-times', 'all-times']);

it('keeps the other language when a privacy policy point is updated', function () {
    $point = OrganizationPrivacyPolicy::create(['content_en' => 'English', 'content_ar' => 'عربي']);

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson("/api/update-organization-point/{$point->id}", ['content_en' => 'New English'])->assertOk();

    expect($point->fresh()->only('content_en', 'content_ar'))->toBe(['content_en' => 'New English', 'content_ar' => 'عربي']);
});

it('lists organizations for the admin picker without a search', function () {
    Organization::factory()->create(['status' => 'published']);

    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson('/api/dashboard/organizations/options')
        ->assertOk()->assertJsonCount(1, 'data');
});

it('saves the organization terms from the admin terms page in the organization terms', function () {
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $id = $admin->postJson('/api/add-oranization-term', ['content_en' => 'Be on time', 'content_ar' => 'التزم'])->assertSuccessful()->json('data.id');
    $admin->postJson("/api/update-oranization-term/{$id}", ['content_en' => 'Arrive early'])->assertOk();

    expect(App\Models\OrganizationTermsCondition::find($id)?->content_en)->toBe('Arrive early');
    expect(App\Models\TermsCondition::count())->toBe(0);

    $admin->deleteJson("/api/oranization-term/{$id}")->assertOk();
    expect(App\Models\OrganizationTermsCondition::count())->toBe(0);
});

it('answers 422, not 500, for bad list filters', function (string $uri) {
    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson("/api/{$uri}")->assertUnprocessable();
})->with([
    'public list' => 'organizations?rating=9',
    'public picker' => 'organizations/options?query[]=a',
    'locations' => 'organizations/locations?category_id=999',
    'admin list' => 'dashboard/organizations?status=unknown',
]);

function organizationForm(array $changes = []): array
{
    return [
        'email' => 'clinic@example.com', 'password' => 'long-enough-1', 'title' => 'Clinic', 'description' => 'Text',
        'confirmation_status' => 1, 'booking_status' => 1, 'open_at' => '09:00', 'close_at' => '17:00',
        'image' => UploadedFile::fake()->image('cover.png'), 'logo' => UploadedFile::fake()->image('logo.png'), ...$changes,
    ];
}

it('creates an organization from the admin screen with its relations', function () {
    $category = organizationCategory('Dental');

    $created = actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->post('/api/dashboard/organizations', organizationForm([
            'categories' => json_encode([$category->id]), 'benefits' => json_encode([['title' => 'Parking']]),
            'location' => json_encode(['address' => 'Muscat']),
        ]), ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.location.address', 'Muscat')->json('data');

    foreach (['image', 'logo'] as $file) {
        File::delete(public_path(parse_url($created[$file], PHP_URL_PATH)));
    }
    $organization = Organization::sole();
    expect($organization->categories->pluck('id')->all())->toBe([$category->id])
        ->and($organization->benefits->pluck('title')->all())->toBe(['Parking']);
});

// Regression: a failure while saving answered 201 with the error inside data.
it('answers an error status when an organization cannot be created', function () {
    Organization::factory()->create(['title' => 'Clinic']);

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->post('/api/dashboard/organizations', organizationForm(), ['Accept' => 'application/json'])
        ->assertUnprocessable();

    expect(Organization::count())->toBe(1);
});

it('filters the admin list by the categories parameter', function () {
    [$listed, $other] = Organization::factory()->count(2)->create();
    $category = organizationCategory('Dental');
    $listed->categories()->attach($category->id);

    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson("/api/dashboard/organizations?categories={$category->id}")
        ->assertOk()->assertJsonPath('data.*.id', [$listed->id]);
});
