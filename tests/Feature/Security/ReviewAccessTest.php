<?php

use App\Models\Organization;
use App\Models\OrganizationReview;
use App\Models\ReviewLikesCheck;
use App\Models\User;

it('saves a review under the signed-in user, ignoring user_id and like_counts', function () {
    $caller = User::factory()->create();
    $organization = Organization::factory()->create();

    actingAsAccount($caller)->postJson('/api/add-review', [
        'user_id' => User::factory()->create()->id,
        'organization_id' => $organization->id,
        'stars' => 4,
        'head_line' => 'Good visit',
        'content' => 'Friendly staff.',
        'like_counts' => 500,
    ])->assertCreated();

    expect(OrganizationReview::sole())->user_id->toBe($caller->id)->like_counts->toBe(0);
});

it('lets only the author or an admin delete a review', function () {
    $review = OrganizationReview::factory()->create();

    actingAsAccount(User::factory()->create())
        ->deleteJson("/api/organization-reviews/{$review->id}")
        ->assertForbidden();
    expect(OrganizationReview::find($review->id))->not->toBeNull();

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->deleteJson("/api/organization-reviews/{$review->id}")
        ->assertSuccessful();
    expect(OrganizationReview::find($review->id))->toBeNull();
});

it('records a like for the signed-in user', function () {
    $review = OrganizationReview::factory()->create();
    $caller = User::factory()->create();

    actingAsAccount($caller)->postJson('/api/react-review', [
        'user_id' => $review->user_id,
        'organization_id' => $review->organization_id,
        'review_id' => $review->id,
    ])->assertCreated();

    expect(ReviewLikesCheck::sole()->user_id)->toBe($caller->id);
});

it('does not let a user remove someone else\'s like', function () {
    $review = OrganizationReview::factory()->create();
    $like = ReviewLikesCheck::forceCreate([
        'user_id' => $review->user_id,
        'organization_id' => $review->organization_id,
        'review_id' => $review->id,
    ]);

    actingAsAccount(User::factory()->create())
        ->deleteJson("/api/review-like/{$review->id}/{$like->user_id}")
        ->assertForbidden();

    expect(ReviewLikesCheck::find($like->id))->not->toBeNull();
});
