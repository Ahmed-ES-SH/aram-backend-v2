<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

class CheckCouponRequest extends BaseFormRequest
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
            'code' => 'required|string|max:50',
            // Needed when the coupon gives a free card.
            'card_id' => 'nullable|integer|exists:cards,id',
        ];
    }
}
