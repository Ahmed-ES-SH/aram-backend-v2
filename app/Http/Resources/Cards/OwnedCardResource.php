<?php

namespace App\Http\Resources\Cards;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\OwnedCard
 */
class OwnedCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'card_number' => $this->maskedNumber(),
        ];
    }

    private function maskedNumber(): ?string
    {
        return $this->card_number === null ? null : '**** **** **** '.substr($this->card_number, -4);
    }
}
