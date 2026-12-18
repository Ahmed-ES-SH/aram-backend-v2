<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

class SearchPromotersRequest extends BaseFormRequest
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
            // Free text matched against the name, email, phone and referral code.
            'query' => 'required|string|max:255',
        ];
    }
}
