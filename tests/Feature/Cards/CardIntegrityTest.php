<?php

use App\Models\Card;
use App\Models\CardCategory;
use App\Models\OwnedCard;
use App\Models\User;
use App\Services\Cards\OwnedCardIssuer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

function boughtCardCatalogue(): Card
{
    $category = CardCategory::create([
        'title_en' => 'Health', 'title_ar' => 'صحة', 'bg_color' => '#ffffff',
        'icon_name' => 'heart', 'image' => 'https://example.test/c.png', 'is_active' => true,
    ]);

    return Card::create([
        'title' => 'Gold', 'description' => 'Gold card', 'price' => 100, 'duration' => 12,
        'image' => 'https://example.test/g.png', 'active' => true, 'category_id' => $category->id,
    ]);
}

/** An issuer whose card numbers come from the given list, in order. */
function issuerWithNumbers(array $numbers): OwnedCardIssuer
{
    return new class($numbers) extends OwnedCardIssuer
    {
        public function __construct(private array $numbers) {}

        protected function cardNumber(): string
        {
            return array_shift($this->numbers);
        }
    };
}

function cardOwnerAttributes(): array
{
    return ['owner_id' => User::factory()->create()->id, 'owner_type' => 'user', 'status' => 'active'];
}

it('keeps the leading zeros of a security code', function () {
    $card = OwnedCard::create([...cardOwnerAttributes(), 'card_number' => '4000000000000001', 'cvv' => '007']);

    expect($card->fresh()->cvv)->toBe('007');
});

it('tries a new card number when the first one is taken', function () {
    $taken = OwnedCard::create([...cardOwnerAttributes(), 'card_number' => '1111111111111111']);

    $issued = issuerWithNumbers(['1111111111111111', '2222222222222222'])->issue(cardOwnerAttributes());

    expect($issued->card_number)->toBe('2222222222222222')
        ->and($issued->cvv)->toMatch('/^\d{3}$/')
        ->and($taken->fresh()->card_number)->toBe('1111111111111111');
});

it('gives up after five taken numbers', function () {
    OwnedCard::create([...cardOwnerAttributes(), 'card_number' => '1111111111111111']);

    issuerWithNumbers(array_fill(0, 5, '1111111111111111'))->issue(cardOwnerAttributes());
})->throws(UniqueConstraintViolationException::class);

it('refuses to delete a card or its category once the card has been bought', function () {
    $card = boughtCardCatalogue();
    OwnedCard::create([...cardOwnerAttributes(), 'card_id' => $card->id, 'card_number' => '4000000000000002']);
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $admin->deleteJson("/api/dashboard/cards/{$card->id}")->assertStatus(409);
    $admin->deleteJson("/api/dashboard/card-categories/{$card->category_id}")->assertStatus(409);

    expect(Card::find($card->id))->not->toBeNull()
        ->and(OwnedCard::count())->toBe(1);
});

it('answers the featured cards from the cache and shows an edit on the next request', function () {
    $card = boughtCardCatalogue();
    $this->getJson('/api/cards/featured')->assertJsonPath('data.0.title', 'Gold');

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->getJson('/api/cards/featured')->assertOk();
    expect(DB::getQueryLog())->toBeEmpty();
    DB::disableQueryLog();

    $card->update(['title' => 'Platinum']);

    $this->getJson('/api/cards/featured')->assertJsonPath('data.0.title', 'Platinum');
});
