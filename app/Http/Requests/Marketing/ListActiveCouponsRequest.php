<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

class ListActiveCouponsRequest extends BaseFormRequest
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
            // Free text matched against the code, title and description.
            'query' => 'nullable|string|max:255',
        ];
    }
}
