<?php

use App\Models\Card;
use App\Models\CardCategory;
use App\Models\Organization;
use App\Models\OwnedCard;
use App\Models\User;

/*
 * Only the owner or an admin may list an account's cards, and nobody gets the full
 * card number or its security code.
 */

function ownedCardFor(string $ownerType, int $ownerId): OwnedCard
{
    $category = CardCategory::create([
        'title_en' => 'Health', 'title_ar' => 'صحة', 'bg_color' => '#ffffff',
        'icon_name' => 'heart', 'image' => 'https://example.test/c.png', 'is_active' => true,
    ]);
    $card = Card::create([
        'title' => 'Gold', 'description' => 'Gold card', 'price_before_discount' => 120,
        'price' => 100, 'duration' => 12, 'image' => 'https://example.test/g.png',
        'active' => true, 'category_id' => $category->id,
    ]);

    return OwnedCard::create([
        'owner_id' => $ownerId, 'owner_type' => $ownerType, 'card_id' => $card->id,
        'card_number' => '4000123412341234', 'cvv' => 123,
    ]);
}

function ownedCardsUrl(string $ownerType, int $ownerId): string
{
    return "/api/cards-account?owner_id={$ownerId}&owner_type={$ownerType}";
}

it("refuses to list another user's cards", function () {
    $owner = User::factory()->create();
    ownedCardFor('user', $owner->id);

    $this->actingAs(User::factory()->create(), 'sanctum')
        ->getJson(ownedCardsUrl('user', $owner->id))
        ->assertForbidden()
        ->assertJsonMissingPath('data');
});

it('refuses a user whose id matches an organization owner', function () {
    $user = User::factory()->create();
    $organization = Organization::factory()->create(['id' => $user->id]);
    ownedCardFor('organization', $organization->id);

    $this->actingAs($user, 'sanctum')
        ->getJson(ownedCardsUrl('organization', $organization->id))
        ->assertForbidden();
});

it('lists a user their own cards', function () {
    $owner = User::factory()->create();
    ownedCardFor('user', $owner->id);

    $this->actingAs($owner, 'sanctum')
        ->getJson(ownedCardsUrl('user', $owner->id))
        ->assertOk()
        ->assertJsonPath('data.owner.id', $owner->id);
});

it('shows only the last four digits of a card and never its security code', function (string $caller) {
    $owner = User::factory()->create();
    ownedCardFor('user', $owner->id);
    $account = $caller === 'owner' ? $owner : User::factory()->create(['role' => 'admin']);

    actingAsAccount($account)->getJson(ownedCardsUrl('user', $owner->id))
        ->assertOk()
        ->assertJsonPath('data.cards.0.card_number', '**** **** **** 1234')
        ->assertJsonPath('data.cards.0.card.title', 'Gold')
        ->assertJsonMissingPath('data.cards.0.cvv');
})->with(['owner', 'admin']);

it('lists an organization its own cards', function () {
    $organization = Organization::factory()->create();
    ownedCardFor('organization', $organization->id);

    actingAsAccount($organization)
        ->getJson(ownedCardsUrl('organization', $organization->id))
        ->assertOk()
        ->assertJsonPath('data.owner.id', $organization->id);
});

it("lets an admin list any account's cards", function () {
    $owner = User::factory()->create();
    ownedCardFor('user', $owner->id);

    $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum')
        ->getJson(ownedCardsUrl('user', $owner->id))
        ->assertOk();
});
