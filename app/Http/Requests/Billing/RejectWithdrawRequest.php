<?php

namespace App\Http\Requests\Billing;

use App\Http\Requests\BaseFormRequest;

class RejectWithdrawRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'note' => 'nullable|string|max:1000',
        ];
    }
}
