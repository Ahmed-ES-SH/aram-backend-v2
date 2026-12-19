<?php

use App\Models\Organization;
use App\Models\OrganizationReview;
use App\Models\ReviewLikesCheck;
use App\Models\User;

it('lists organizations for the selection table to admins only', function () {
    Organization::factory()->create();

    $this->getJson('/api/organizations-for-selection-table')->assertUnauthorized();
    actingAsAccount(User::factory()->create())->getJson('/api/organizations-for-selection-table')->assertForbidden();
    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson('/api/organizations-for-selection-table')->assertOk();
});

it('shows an unpublished organization only to itself and to admins', function () {
    $organization = Organization::factory()->create(['status' => 'under_review']);
    $url = "/api/organizations/{$organization->id}";

    $this->getJson($url)->assertNotFound();
    actingAsAccount(User::factory()->create())->getJson($url)->assertNotFound();
    actingAsAccount($organization)->getJson($url)->assertOk();
    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson($url)->assertOk();
    $this->getJson('/api/organizations/'.Organization::factory()->create(['status' => 'published'])->id)->assertOk();
});

it('lists review likes only for the signed-in user', function () {
    $review = OrganizationReview::factory()->create();
    $user = User::factory()->create();
    $like = new ReviewLikesCheck;
    $like->forceFill(['user_id' => $user->id, 'review_id' => $review->id, 'organization_id' => $review->organization_id])->save();
    $url = "/api/review-like-user/{$review->organization_id}/{$user->id}";

    $this->getJson($url)->assertOk()->assertJsonPath('data', []);
    actingAsAccount(User::factory()->create())->getJson($url)->assertOk()->assertJsonPath('data', []);
    actingAsAccount($user)->getJson($url)->assertOk()->assertJsonPath('data', [$review->id]);
});
