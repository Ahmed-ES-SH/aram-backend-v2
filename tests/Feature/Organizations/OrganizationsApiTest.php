<?php

use App\Models\Appointment;
use App\Models\Category;
use App\Models\Offer;
use App\Models\Organization;
use App\Models\OrganizationReview;
use App\Models\OrganizationTermsCondition;
use App\Models\ReviewLikesCheck;
use App\Models\User;
use Illuminate\Support\Facades\Event;

/*
 * The Organizations REST routes: organizations, appointments, offers, reviews, and terms and policy points.
 */

function organizationsAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

function offerFor(Organization $organization, array $attributes = []): Offer
{
    $category = Category::create(['title_en' => 'Dental', 'title_ar' => 'Dental', 'bg_color' => '#fff', 'icon_name' => 'tooth', 'image' => 'x.png']);

    return Offer::create([
        'title' => 'Ten off', 'discount_type' => 'percentage', 'discount_value' => 10, 'status' => 'active',
        'start_date' => now()->toDateString(), 'end_date' => now()->addMonth()->toDateString(),
        'organization_id' => $organization->id, 'category_id' => $category->id, ...$attributes,
    ]);
}

it('serves the public organization lists at the new URLs', function () {
    $organization = Organization::factory()->create(['status' => 'published', 'active' => 1]);

    $this->getJson('/api/organizations')->assertOk()->assertJsonPath('data.0.id', $organization->id);
    $this->getJson('/api/organizations/top')->assertOk()->assertJsonPath('data.0.id', $organization->id);
    $this->getJson('/api/organizations/active')->assertOk()->assertJsonPath('data.0.id', $organization->id);
    $this->getJson('/api/organizations/options')->assertOk()->assertJsonPath('data.0.id', $organization->id);
    $this->getJson('/api/organizations/ids')->assertOk()->assertJsonPath('data.0.id', $organization->id);
    $this->getJson('/api/organizations/count')->assertOk()->assertJsonPath('data', 1);
    $this->getJson('/api/organizations/locations')->assertOk()->assertJsonPath('data.0.id', $organization->id);
    $this->getJson('/api/organizations/active?limit=101')->assertUnprocessable();
});

it('shows one organization and answers 404 for a missing one', function () {
    $organization = Organization::factory()->create(['status' => 'published']);

    $this->getJson("/api/organizations/{$organization->id}")->assertOk()->assertJsonPath('data.id', $organization->id);
    $this->getJson("/api/organizations/{$organization->id}/working-hours")->assertOk()
        ->assertJsonPath('data.open_at', $organization->open_at);
    $this->getJson('/api/organizations/999999')->assertNotFound();
});

it('lets an organization update, check the password of and delete itself', function () {
    $organization = Organization::factory()->create();

    actingAsAccount($organization)->putJson("/api/organizations/{$organization->id}", ['title' => 'New name'])->assertOk();
    expect($organization->fresh()->title)->toBe('New name');

    actingAsAccount($organization)->postJson("/api/organizations/{$organization->id}/password-check", ['password' => 'password'])->assertOk();
    actingAsAccount($organization)->postJson("/api/organizations/{$organization->id}/password-check", ['password' => 'wrong'])->assertUnauthorized();

    actingAsAccount(User::factory()->create())->deleteJson("/api/organizations/{$organization->id}")->assertForbidden();
    actingAsAccount($organization)->deleteJson("/api/organizations/{$organization->id}")->assertOk();
    expect(Organization::find($organization->id))->toBeNull();
});

it('keeps the admin organization screens for admins', function () {
    Organization::factory()->create(['status' => 'published']);

    actingAsAccount(User::factory()->create())->getJson('/api/dashboard/organizations/table')->assertForbidden();
    organizationsAdmin()->getJson('/api/dashboard/organizations/table')->assertOk()->assertJsonCount(1, 'data');
    organizationsAdmin()->getJson('/api/dashboard/organizations/ids')->assertOk()->assertJsonCount(1, 'data');
    organizationsAdmin()->getJson('/api/dashboard/organizations/options')->assertOk()->assertJsonCount(1, 'data');
});

it('searches the admin organizations table by name', function () {
    Organization::factory()->create(['title' => 'Sunrise Clinic']);
    Organization::factory()->create(['title' => 'Harbor Dental']);

    organizationsAdmin()->getJson('/api/dashboard/organizations/table?query=Sunrise')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Sunrise Clinic');
});

it('books, cancels and deletes an appointment at the new URLs', function () {
    Event::fake();
    $organization = Organization::factory()->create();
    $appointment = Appointment::factory()->create(['organization_id' => $organization->id]);
    $user = $appointment->user;

    actingAsAccount($user)->getJson("/api/accounts/user/{$user->id}/appointments")->assertOk()->assertJsonPath('data.0.id', $appointment->id);
    actingAsAccount($user)->postJson("/api/appointments/{$appointment->id}/cancel")->assertOk();
    actingAsAccount($user)->deleteJson("/api/appointments/{$appointment->id}")->assertOk();
    expect(Appointment::find($appointment->id))->toBeNull();

    $this->getJson("/api/organizations/{$organization->id}/booked-times")->assertNotFound();
});

it('lets an organization block times in its calendar', function () {
    $organization = Organization::factory()->create();
    $start = now()->addDay()->setTime(10, 0);

    actingAsAccount($organization)->postJson("/api/organizations/{$organization->id}/blocked-times", [
        'appointments' => [['start_time' => $start->toDateTimeString(), 'end_time' => $start->copy()->addHour()->toDateTimeString()]],
    ])->assertOk()->assertJsonPath('data.inserted_count', 1);

    $this->getJson("/api/organizations/{$organization->id}/booked-times")->assertOk()->assertJsonPath('data.count', 1);
});

it('serves offers at the new URLs and caps the page size', function () {
    $organization = Organization::factory()->create();
    $offer = offerFor($organization);

    $this->getJson('/api/offers')->assertOk()->assertJsonPath('data.0.id', $offer->id);
    $this->getJson('/api/offers?per_page=101')->assertUnprocessable();
    $this->getJson("/api/organizations/{$organization->id}/offers")->assertOk()->assertJsonPath('data.0.id', $offer->id);
    actingAsAccount($organization)->getJson("/api/organizations/{$organization->id}/offers/all")->assertOk()->assertJsonPath('data.0.id', $offer->id);
    actingAsAccount($organization)->getJson("/api/offers/{$offer->id}")->assertOk()->assertJsonPath('data.id', $offer->id);
    actingAsAccount($organization)->getJson('/api/offers/999999')->assertNotFound();
    actingAsAccount($organization)->getJson('/api/account-offers')->assertUnprocessable();
});

it('lets an admin update, change the status of and delete an offer', function () {
    $offer = offerFor(Organization::factory()->create());

    organizationsAdmin()->putJson("/api/dashboard/offers/{$offer->id}", ['title' => 'Twenty off'])->assertOk();
    organizationsAdmin()->patchJson("/api/dashboard/offers/{$offer->id}/status", ['status' => 'expired'])->assertOk();
    organizationsAdmin()->patchJson("/api/dashboard/offers/{$offer->id}/status", ['status' => 'gone'])->assertUnprocessable();
    expect($offer->fresh()->only('title', 'status'))->toBe(['title' => 'Twenty off', 'status' => 'expired']);

    organizationsAdmin()->deleteJson("/api/dashboard/offers/{$offer->id}")->assertOk();
    expect(Offer::find($offer->id))->toBeNull();
});

it('adds, summarizes, likes and deletes reviews at the new URLs', function () {
    Event::fake();
    $organization = Organization::factory()->create();
    $user = User::factory()->create();

    $id = actingAsAccount($user)->postJson('/api/organization-reviews', [
        'organization_id' => $organization->id, 'stars' => 4, 'head_line' => 'Good', 'content' => 'Kind staff.',
    ])->assertCreated()->json('data.id');

    $this->getJson("/api/organizations/{$organization->id}/reviews")->assertOk()->assertJsonPath('data.0.id', $id);
    $this->getJson("/api/organizations/{$organization->id}/reviews/summary")->assertOk()
        ->assertJsonPath('total_reviews', 1)->assertJsonPath('reviews_count_by_stars.4.count', 1);

    actingAsAccount($user)->postJson("/api/organization-reviews/{$id}/likes")->assertCreated();
    expect(OrganizationReview::find($id)->like_counts)->toBe(1);
    expect(ReviewLikesCheck::first()->organization_id)->toBe($organization->id);
    $this->getJson("/api/organizations/{$organization->id}/review-likes/{$user->id}")->assertOk()->assertJsonPath('data', [$id]);
    actingAsAccount($user)->deleteJson("/api/organization-reviews/{$id}/likes")->assertOk();
    expect(OrganizationReview::find($id)->like_counts)->toBe(0);

    actingAsAccount($user)->deleteJson("/api/organization-reviews/{$id}")->assertOk()->assertJsonPath('data', 'Review deleted successfully.');
});

it('refuses a review like without a review with 422', function () {
    actingAsAccount(User::factory()->create())->postJson('/api/react-review', [])->assertUnprocessable();
});

it('lets admins manage the terms and policy points', function () {
    $id = organizationsAdmin()->postJson('/api/dashboard/organization-terms', ['content_en' => 'Be on time', 'content_ar' => 'التزم بالموعد'])
        ->assertCreated()->json('data.id');
    organizationsAdmin()->putJson("/api/dashboard/organization-terms/{$id}", ['content_en' => 'Arrive early'])->assertOk();
    expect(OrganizationTermsCondition::find($id)->only('content_en', 'content_ar'))->toBe(['content_en' => 'Arrive early', 'content_ar' => 'التزم بالموعد']);
    $this->getJson('/api/organization-terms')->assertOk()->assertJsonCount(1, 'data');
    actingAsAccount(User::factory()->create())->postJson('/api/dashboard/organization-terms', ['content_en' => 'x', 'content_ar' => 'x'])->assertForbidden();
    organizationsAdmin()->deleteJson("/api/dashboard/organization-terms/{$id}")->assertOk();

    $policy = organizationsAdmin()->postJson('/api/dashboard/organization-policies', ['content_en' => 'We keep data safe', 'content_ar' => 'نحافظ على البيانات'])
        ->assertCreated()->json('id');
    $this->getJson('/api/organization-policies')->assertOk()->assertJsonCount(1, 'data');
    organizationsAdmin()->deleteJson("/api/dashboard/organization-policies/{$policy}")->assertOk();
});

it('keeps the old Organizations URLs working as deprecated aliases', function (string $method, string $url, string $successor) {
    $organization = Organization::factory()->create(['status' => 'published']);
    $url = str_replace('{org}', (string) $organization->id, $url);

    $response = organizationsAdmin()->json($method, $url);

    expect($response->status())->toBeLessThan(500);
    $response->assertHeader('Deprecation');
    expect($response->headers->get('Link'))->toContain($successor);
})->with([
    'public list' => ['GET', '/api/public-organizations', '/api/organizations'],
    'top' => ['GET', '/api/top-public-organizations', '/api/organizations/top'],
    'working hours' => ['GET', '/api/organization-time-work/{org}', '/api/organizations/{organization}/working-hours'],
    'terms' => ['GET', '/api/organiztions-terms', '/api/organization-terms'],
    'reviews' => ['GET', '/api/org-reviews-numbers/{org}', '/api/organizations/{organization}/reviews/summary'],
    'active offers' => ['GET', '/api/active-offers', '/api/offers'],
    'admin table' => ['GET', '/api/dashboard/organizations-table', '/api/dashboard/organizations/table'],
]);

it('sends no Deprecation header on the new URLs', function () {
    $this->getJson('/api/organizations/count')->assertOk()->assertHeaderMissing('Deprecation');
});
