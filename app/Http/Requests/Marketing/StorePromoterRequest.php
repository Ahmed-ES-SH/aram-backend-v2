<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

class StorePromoterRequest extends BaseFormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'promoter_type' => 'required|in:user,organization',
            'promoter_id' => 'required|integer',
            'referral_code' => 'required|string|max:255|unique:promoters,referral_code',
            'discount_percentage' => 'required|numeric|decimal:0,2|between:0,100',
            'status' => 'required|in:active,disabled',
        ];
    }
}
