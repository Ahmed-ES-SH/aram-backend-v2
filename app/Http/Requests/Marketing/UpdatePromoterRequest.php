<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

class UpdatePromoterRequest extends BaseFormRequest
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
            'status' => 'sometimes|in:active,disabled',
            'discount_percentage' => 'sometimes|numeric|min:0|max:100',
            'referral_code' => 'sometimes|string|max:255',
        ];
    }
}
