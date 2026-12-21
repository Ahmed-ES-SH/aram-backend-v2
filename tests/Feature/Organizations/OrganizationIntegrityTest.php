<?php

use App\Models\Appointment;
use App\Models\Organization;
use App\Models\OrganizationReview;
use App\Models\ReviewLikesCheck;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

it('keeps the organization rating and review count in step with its reviews', function () {
    $organization = Organization::factory()->create();

    $first = OrganizationReview::factory()->create(['organization_id' => $organization->id, 'stars' => 5]);
    OrganizationReview::factory()->create(['organization_id' => $organization->id, 'stars' => 3]);
    expect($organization->fresh())->rating->toEqual(4)->reviews_count->toBe(2);

    $first->update(['stars' => 1]);
    expect($organization->fresh())->rating->toEqual(2);

    $first->delete();
    expect($organization->fresh())->rating->toEqual(3)->reviews_count->toBe(1);
});

it('refuses a booking that overlaps a pending or confirmed one', function () {
    Mail::fake();
    $organization = Organization::factory()->create();
    $day = now()->addDay()->format('Y-m-d');
    Appointment::factory()->create([
        'organization_id' => $organization->id,
        'start_time' => "$day 10:00:00",
        'end_time' => "$day 10:30:00",
        'status' => 'confirmed',
    ]);

    actingAsAccount(User::factory()->create());

    $this->postJson("/api/organizations/{$organization->id}/appointments", [
        'start_time' => "$day 10:15",
        'is_paid' => 0,
    ])->assertStatus(409);

    $this->postJson("/api/organizations/{$organization->id}/appointments", [
        'start_time' => "$day 10:30",
        'is_paid' => 0,
    ])->assertCreated();
});

it('frees a slot once its booking is cancelled', function () {
    Mail::fake();
    $organization = Organization::factory()->create();
    $day = now()->addDay()->format('Y-m-d');
    Appointment::factory()->create([
        'organization_id' => $organization->id,
        'start_time' => "$day 11:00:00",
        'end_time' => "$day 11:30:00",
        'status' => 'cancelled_by_user',
    ]);

    $slots = fn () => $this->getJson("/api/organizations/{$organization->id}/available-times?date=$day")
        ->json('data.available_times');
    expect($slots())->toContain('11:00');

    actingAsAccount(User::factory()->create());
    $this->postJson("/api/organizations/{$organization->id}/appointments", [
        'start_time' => "$day 11:00",
        'is_paid' => 0,
    ])->assertCreated();

    expect($slots())->not->toContain('11:00');
});

it('ignores a rating the organization sends with its own unchanged email', function () {
    $organization = Organization::factory()->create();

    actingAsAccount($organization)->putJson("/api/organizations/{$organization->id}", [
        'email' => $organization->email,
        'rating' => 5,
    ])->assertOk();

    expect($organization->fresh()->rating)->toEqual(0);
});

it('stores a like once and counts it once', function () {
    $review = OrganizationReview::factory()->create();
    $user = User::factory()->create();

    actingAsAccount($user)->postJson("/api/organization-reviews/{$review->id}/likes")->assertCreated();
    actingAsAccount($user)->postJson("/api/organization-reviews/{$review->id}/likes")->assertOk();

    expect(ReviewLikesCheck::count())->toBe(1)
        ->and($review->fresh()->like_counts)->toBe(1);

    actingAsAccount($user)->deleteJson("/api/organization-reviews/{$review->id}/likes")->assertOk();
    expect($review->fresh()->like_counts)->toBe(0);
});

it('refuses an organization token on unlike, so it can never remove a user\'s like', function () {
    $review = OrganizationReview::factory()->create();
    $liker = User::factory()->create(['id' => 9001]);
    // An organization with the same id as the user who liked the review.
    $organization = Organization::factory()->create(['id' => $liker->id]);
    ReviewLikesCheck::forceCreate([
        'user_id' => $liker->id,
        'review_id' => $review->id,
        'organization_id' => $review->organization_id,
    ]);

    actingAsAccount($organization)->deleteJson("/api/organization-reviews/{$review->id}/likes")->assertForbidden();

    expect(ReviewLikesCheck::count())->toBe(1);
});
