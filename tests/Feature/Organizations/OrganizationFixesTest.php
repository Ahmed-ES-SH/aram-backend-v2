<?php

use App\Models\Category;
use App\Models\Organization;
use App\Models\OrganizationPrivacyPolicy;
use App\Models\User;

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
