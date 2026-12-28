<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;
use App\Models\PromoterRatio;

class UpdatePromoterRatiosRequest extends BaseFormRequest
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
            'signup_ratio' => 'sometimes|numeric|min:0|max:'.PromoterRatio::MAX_RATIO,
            'purchase_ratio' => 'sometimes|numeric|min:0|max:'.PromoterRatio::MAX_RATIO,
            'visit_ratio' => 'sometimes|numeric|min:0|max:'.PromoterRatio::MAX_RATIO,
            'service_ratio' => 'sometimes|numeric|min:0|max:'.PromoterRatio::MAX_RATIO,
        ];
    }
}
