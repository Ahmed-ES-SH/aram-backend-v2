<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

class ListAccountCouponsRequest extends BaseFormRequest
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
            'id' => 'required|integer',
            'type' => 'required|in:user,organization',
        ];
    }
}
