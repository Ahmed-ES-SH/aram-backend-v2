<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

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
            'signup_ratio' => 'sometimes|numeric|min:0',
            'purchase_ratio' => 'sometimes|numeric|min:0',
            'visit_ratio' => 'sometimes|numeric|min:0',
            'service_ratio' => 'sometimes|numeric|min:0',
        ];
    }
}
