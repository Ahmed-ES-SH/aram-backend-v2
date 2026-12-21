<?php

namespace App\Services\Cards;

use App\Models\OwnedCard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Creates a bought card with a new 16-digit number and a 3-digit security code.
 */
class OwnedCardIssuer
{
    /** A clash among 10^16 numbers is rare; a few tries are plenty. */
    private const MAX_ATTEMPTS = 5;

    /**
     * @param  array<string, mixed>  $attributes  the card's other columns: owner, card_id, dates, status
     */
    public function issue(array $attributes): OwnedCard
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                // A savepoint per try, so a clash doesn't spoil an outer transaction.
                return DB::transaction(fn () => OwnedCard::create([
                    ...$attributes,
                    'card_number' => $this->cardNumber(),
                    'cvv' => $this->securityCode(),
                ]));
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt === self::MAX_ATTEMPTS) {
                    throw $e;
                }
            }
        }
    }

    protected function cardNumber(): string
    {
        return implode('', array_map(fn () => (string) random_int(1000, 9999), range(1, 4)));
    }

    private function securityCode(): string
    {
        return str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);
    }
}
