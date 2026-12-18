<?php

namespace App\Http\Requests\Cards;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Names the account whose bought cards are listed.
 */
class ListOwnedCardsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'owner_id' => 'required|integer',
            'owner_type' => 'required|in:user,organization',
        ];
    }
}
