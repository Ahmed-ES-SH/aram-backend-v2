<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

class StorePromoterActivity extends BaseFormRequest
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
            'ref_code' => 'required|string|max:255',
            'activity_type' => 'required|in:signup,purchase,visit',
            'country' => 'nullable|string|max:100',
            'device_type' => 'nullable|string|max:100',
            'browser' => 'nullable|string|max:100',
            // The account the activity is about, such as the member who signed up.
            'member_id' => 'nullable|integer',
            'member_type' => 'nullable|in:user,organization',
        ];
    }
}
