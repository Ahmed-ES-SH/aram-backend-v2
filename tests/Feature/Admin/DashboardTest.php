<?php

use App\Models\Organization;
use App\Models\User;
use App\Support\Locations\OmanCities;

function dashboardAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

function organizationAt(float $lat, float $lng): Organization
{
    return Organization::factory()->create(['location' => ['address' => 'x', 'coordinates' => ['lat' => $lat, 'lng' => $lng]]]);
}

it('stores the nearest city when an organization saves its location', function () {
    $organization = organizationAt(23.60, 58.40);
    expect($organization->fresh()->city)->toBe('مسقط');

    $organization->update(['location' => ['coordinates' => ['lat' => 17.02, 'lng' => 54.09]]]);
    expect($organization->fresh()->city)->toBe('صلالة');
});

it('finds the city of a location stored as JSON encoded twice, or none without coordinates', function () {
    $twice = json_encode(json_encode(['coordinates' => ['lat' => 23.60, 'lng' => 58.40]]));

    expect(OmanCities::nearestTo($twice))->toBe('مسقط')
        ->and(OmanCities::nearestTo(['address' => 'no point']))->toBeNull()
        ->and(OmanCities::nearestTo(null))->toBeNull();
});

it('counts organizations per city from the stored city, in the chart\'s city order', function () {
    organizationAt(17.02, 54.09);
    organizationAt(23.60, 58.40);
    organizationAt(23.61, 58.41);
    Organization::factory()->create(['location' => null]);

    dashboardAdmin()->getJson('/api/dashboard/charts', ['Accept-Language' => 'ar'])
        ->assertJsonPath('data.organizations', [
            ['name' => 'مسقط', 'value' => 2, 'color' => '#FF5733'],
            ['name' => 'صلالة', 'value' => 1, 'color' => '#33C1FF'],
            ['name' => 'مدينة غير محددة', 'value' => 1, 'color' => '#9CA3AF'],
        ]);
});

it('keeps a city\'s colour when the cities before it have no organizations', function () {
    organizationAt(17.02, 54.09);

    dashboardAdmin()->getJson('/api/dashboard/charts')
        ->assertJsonPath('data.organizations', [['name' => 'Salalah', 'value' => 1, 'color' => '#33C1FF']]);
});

it('names the chart months in the language of each request', function () {
    $admin = dashboardAdmin();

    $admin->getJson('/api/dashboard/charts', ['Accept-Language' => 'ar'])->assertJsonPath('data.users.0.month', 'يناير');
    $admin->getJson('/api/dashboard/charts', ['Accept-Language' => 'en'])->assertJsonPath('data.users.0.month', 'January')
        ->assertJsonPath('data.users.11.month', 'December');
});

it('counts a sign-up in its month in Oman, four hours ahead of UTC', function () {
    $this->travelTo('2026-06-15 12:00:00');
    $admin = User::factory()->create(['role' => 'admin', 'created_at' => '2026-06-15 00:00:00']);
    User::factory()->create(['created_at' => '2025-12-31 21:00:00']);
    User::factory()->create(['created_at' => '2026-03-31 21:00:00']);

    $users = actingAsAccount($admin)->getJson('/api/dashboard/charts')->json('data.users');

    expect(array_column($users, 'users'))->toBe([1, 0, 0, 1, 0, 1, 0, 0, 0, 0, 0, 0]);
});

it('identifies each service on the chart, though the short labels collide', function () {
    $first = servicePage();
    $first->update(['slug' => 'web-development']);
    $second = servicePage();
    $second->update(['slug' => 'web-development-v2']);

    $services = dashboardAdmin()->getJson('/api/dashboard/charts')->json('data.services');

    expect(collect($services)->pluck('slug', 'id')->all())
        ->toEqual([$first->id => 'web-development', $second->id => 'web-development-v2']);
});

it('serves the dashboard numbers from the cache for five minutes', function () {
    $admin = dashboardAdmin();
    $admin->getJson('/api/dashboard/stats')->assertJsonPath('data.usersCount', 1);

    User::factory()->create();
    $admin->getJson('/api/dashboard/stats')->assertJsonPath('data.usersCount', 1);

    $this->travel(6)->minutes();
    $admin->getJson('/api/dashboard/stats')->assertJsonPath('data.usersCount', 2);
});

it('limits an admin to 300 requests a minute', function () {
    $admin = dashboardAdmin();
    for ($i = 0; $i < 300; $i++) {
        $admin->getJson('/api/dashboard/stats')->assertOk();
    }

    $admin->getJson('/api/dashboard/stats')->assertTooManyRequests();
});
