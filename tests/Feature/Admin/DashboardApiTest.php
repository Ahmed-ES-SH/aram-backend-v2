<?php

use App\Models\User;

/*
 * The admin dashboard numbers and charts.
 */

it('counts the dashboard numbers at the new and the old URL', function () {
    User::factory()->count(2)->create();
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $admin->getJson('/api/dashboard/stats')->assertOk()->assertJsonPath('data.usersCount', 3);
    $admin->getJson('/api/dashboard-main-page-stats')->assertOk()->assertHeader('Deprecation', 'true');
});

it('counts this year\'s sign-ups in their month on the chart', function () {
    User::factory()->create(['created_at' => now()->startOfYear()->addMonths(2)]);
    User::factory()->create(['created_at' => now()->subYear()]);

    actingAsAccount(User::factory()->create(['role' => 'admin', 'created_at' => now()->startOfYear()]))
        ->getJson('/api/dashboard/charts')
        ->assertOk()
        ->assertJsonPath('data.users.0.users', 1)
        ->assertJsonPath('data.users.2.users', 1)
        ->assertJsonPath('data.users.5.users', 0);
});
