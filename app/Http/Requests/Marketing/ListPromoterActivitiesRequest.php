<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

class ListPromoterActivitiesRequest extends BaseFormRequest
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
            'account_type' => 'required|in:user,organization',
            'account_id' => 'required|integer',
            'page' => 'nullable|integer|min:1',
        ];
    }
}
