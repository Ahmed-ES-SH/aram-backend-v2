<?php

namespace App\Http\Requests\Cards;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Filters for the admin card list. Every filter is optional.
 */
class ListCardsRequest extends FormRequest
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
            'query' => 'nullable|string|max:255',
            'category_id' => 'nullable|integer',
            'active' => 'sometimes|boolean',
            'min_price' => 'nullable|numeric|min:0',
            'max_price' => 'nullable|numeric|min:0',
            'duration' => 'nullable|string|max:255',
            'number_of_promotional_purchases' => 'nullable|integer|min:0',
        ];
    }
}
