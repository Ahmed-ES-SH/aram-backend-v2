<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;
use Illuminate\Validation\Rule;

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
            'discount_percentage' => 'sometimes|numeric|decimal:0,2|between:0,100',
            'referral_code' => ['sometimes', 'string', 'max:255', Rule::unique('promoters', 'referral_code')->ignore($this->route('promoter'))],
        ];
    }
}
