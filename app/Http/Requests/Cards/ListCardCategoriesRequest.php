<?php

namespace App\Http\Requests\Cards;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Optional active/inactive filter for the paginated category list.
 */
class ListCardCategoriesRequest extends FormRequest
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
            'is_active' => 'sometimes|boolean',
        ];
    }

    /**
     * The old /card-categories-by-state URL sends the filter as `state`.
     * Remove this with that URL in the final cleanup phase.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('is_active') && $this->has('state')) {
            $this->merge(['is_active' => $this->input('state')]);
        }
    }
}
