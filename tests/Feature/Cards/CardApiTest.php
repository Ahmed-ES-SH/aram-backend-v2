<?php

use App\Models\Card;
use App\Models\CardCategory;
use App\Models\Keyword;
use App\Models\Organization;
use App\Models\OwnedCard;
use App\Models\User;
use App\Services\Media\ImageService;
use Illuminate\Http\UploadedFile;

/*
 * The card endpoints, plus the old URLs that stay as deprecated aliases until the
 * final cleanup phase. ImageService is mocked where an image is written or deleted,
 * because it moves real files under public/.
 */

function cardsAdmin(): User
{
    return User::factory()->create(['role' => 'admin']);
}

function makeCard(array $attributes = []): Card
{
    $category = CardCategory::create([
        'title_en' => 'Health',
        'title_ar' => 'صحة',
        'bg_color' => '#ffffff',
        'icon_name' => 'heart',
        'image' => 'https://example.test/category.png',
        'is_active' => true,
    ]);

    return Card::create($attributes + [
        'title' => 'Gold card',
        'description' => 'Discounts at partner clinics',
        'price_before_discount' => 120,
        'price' => 100,
        'duration' => 12,
        'image' => 'https://example.test/card.png',
        'active' => true,
        'category_id' => $category->id,
    ]);
}

function fakeCardImageUploads(): void
{
    test()->mock(ImageService::class, function ($mock) {
        $mock->shouldReceive('ImageUploaderwithvariable')->andReturnUsing(function ($request, $model) {
            $model->image = 'https://example.test/uploaded.png';
            $model->save();
        });
        $mock->shouldReceive('deleteOldImage');
        $mock->shouldReceive('deleteStored');
    });
}

it('lists only active cards on the public list', function () {
    makeCard(['title' => 'Visible']);
    makeCard(['title' => 'Hidden', 'active' => false]);

    $this->getJson('/api/cards')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Visible');
});

it('searches the public list by title', function () {
    makeCard(['title' => 'Gold card']);
    makeCard(['title' => 'Silver card']);

    $this->getJson('/api/cards?query=Silver')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Silver card');
});

it('refuses a public page size above 100', function () {
    $this->getJson('/api/cards?limit=101')->assertUnprocessable();
});

it('returns at most eight featured cards', function () {
    foreach (range(1, 9) as $n) {
        makeCard(['title' => "Card {$n}"]);
    }

    $this->getJson('/api/cards/featured')->assertOk()->assertJsonCount(8, 'data');
});

it('shows one card with its category', function () {
    $card = makeCard();

    $this->getJson("/api/cards/{$card->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $card->id)
        ->assertJsonPath('data.category.id', $card->category_id);
});

it('shows a card of a switched-off category to admins only (CARD-201)', function () {
    $card = makeCard();
    $card->category->update(['is_active' => false]);

    $this->getJson("/api/cards/{$card->id}")->assertNotFound();
    actingAsAccount(cardsAdmin())->getJson("/api/cards/{$card->id}")->assertOk();
});

it('answers 404 for a card that does not exist', function () {
    $this->getJson('/api/cards/999999')->assertNotFound();
});

it('filters the admin list by active state', function () {
    makeCard(['title' => 'On']);
    makeCard(['title' => 'Off', 'active' => false]);

    $this->actingAs(cardsAdmin(), 'sanctum')
        ->getJson('/api/dashboard/cards?active=0')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Off');
});

it('keeps the admin card list from non-admins', function () {
    $this->actingAs(User::factory()->create(), 'sanctum')
        ->getJson('/api/dashboard/cards')
        ->assertForbidden();
});

it('creates a card with its benefits and keywords', function (string $keywordField) {
    fakeCardImageUploads();
    $category = makeCard()->category_id;
    $keyword = Keyword::create(['title' => 'dental']);

    $this->actingAs(cardsAdmin(), 'sanctum')
        ->post('/api/dashboard/cards', [
            'title' => 'Family card',
            'description' => 'For the whole family',
            'price_before_discount' => 60,
            'price' => 50,
            'duration' => 6,
            'active' => 1,
            'category_id' => $category,
            'image' => UploadedFile::fake()->create('card.png', 10, 'image/png'),
            'benefits' => json_encode([['title' => 'Free check-up']]),
            'keywords' => json_encode([[$keywordField => $keyword->id]]),
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.title', 'Family card')
        ->assertJsonPath('data.benefits.0.title', 'Free check-up')
        ->assertJsonPath('data.keywords.0.id', $keyword->id);
})->with(['id', 'the older keyword_id' => 'keyword_id']);

it('lists only cards whose category is switched on', function () {
    makeCard(['title' => 'Visible']);
    makeCard(['title' => 'Hidden'])->category->update(['is_active' => false]);

    foreach (['/api/cards', '/api/cards/featured'] as $url) {
        $this->getJson($url)->assertOk()->assertJsonPath('data.*.title', ['Visible']);
    }
});

it('lists cards without an order last', function () {
    makeCard(['title' => 'No order']);
    makeCard(['title' => 'Second', 'order' => 2]);
    makeCard(['title' => 'First', 'order' => 1]);

    $this->getJson('/api/cards')->assertOk()->assertJsonPath('data.*.title', ['First', 'Second', 'No order']);
});

it('filters the admin list by a value of zero', function (string $filter) {
    makeCard(['title' => 'Free', 'price' => 0, 'number_of_promotional_purchases' => 0]);
    makeCard(['title' => 'Paid', 'price' => 10, 'number_of_promotional_purchases' => 3]);

    $this->actingAs(cardsAdmin(), 'sanctum')->getJson("/api/dashboard/cards?{$filter}=0")
        ->assertOk()->assertJsonPath('data.*.title', ['Free']);
})->with(['max_price', 'number_of_promotional_purchases']);

it('updates a card and replaces its benefits', function () {
    $card = makeCard();
    $card->benefits()->create(['title' => 'Old benefit']);

    $this->actingAs(cardsAdmin(), 'sanctum')
        ->putJson("/api/dashboard/cards/{$card->id}", [
            'price' => 80,
            'benefits' => [['title' => 'New benefit']],
        ])
        ->assertOk()
        ->assertJsonPath('data.benefits.0.title', 'New benefit')
        ->assertJsonCount(1, 'data.benefits');

    expect((float) $card->fresh()->price)->toBe(80.0);
});

it('deletes a card with its benefits', function () {
    fakeCardImageUploads();
    $card = makeCard();
    $card->benefits()->create(['title' => 'Benefit']);

    $this->actingAs(cardsAdmin(), 'sanctum')
        ->deleteJson("/api/dashboard/cards/{$card->id}")
        ->assertOk();

    expect(Card::find($card->id))->toBeNull()
        ->and($card->benefits()->count())->toBe(0);
});

it('lists the cards an organization owns, with the owner', function () {
    $card = makeCard();
    $organization = Organization::factory()->create();
    OwnedCard::create(['owner_id' => $organization->id, 'owner_type' => 'organization', 'card_id' => $card->id]);

    actingAsAccount($organization)
        ->getJson("/api/owned-cards?owner_id={$organization->id}&owner_type=organization")
        ->assertOk()
        ->assertJsonPath('data.owner.id', $organization->id)
        ->assertJsonPath('data.cards.0.card.id', $card->id)
        ->assertJsonPath('pagination.total', 1);
});

it('answers 404 to an admin for an owner that does not exist', function () {
    $this->actingAs(cardsAdmin(), 'sanctum')
        ->getJson('/api/owned-cards?owner_id=999999&owner_type=user')
        ->assertNotFound();
});

it('refuses a malformed owner with 422', function () {
    $this->actingAs(User::factory()->create(), 'sanctum')
        ->getJson('/api/owned-cards?owner_id[]=1&owner_type=user')
        ->assertUnprocessable();
});

it('keeps the old card URLs working as deprecated aliases', function () {
    $card = makeCard();

    $this->getJson('/api/public-cards')
        ->assertOk()
        ->assertHeader('Deprecation', 'true')
        ->assertHeader('Link', '</api/cards>; rel="successor-version"');

    $this->getJson('/api/eight-public-cards')->assertOk()->assertHeader('Deprecation', 'true');
    $this->getJson("/api/get-card/{$card->id}")->assertOk()->assertHeader('Deprecation', 'true');

    $this->actingAs(cardsAdmin(), 'sanctum')
        ->postJson("/api/dashboard/update-card/{$card->id}", ['title' => 'Renamed'])
        ->assertOk()
        ->assertHeader('Deprecation', 'true')
        ->assertJsonPath('data.title', 'Renamed');
});
