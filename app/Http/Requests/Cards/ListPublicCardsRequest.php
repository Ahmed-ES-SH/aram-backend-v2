<?php

namespace App\Http\Requests\Cards;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Search and paging for the public card list.
 */
class ListPublicCardsRequest extends FormRequest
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
            // Cards per page. Capped so one request can't load the whole table.
            'limit' => 'nullable|integer|min:1|max:100',
        ];
    }
}
