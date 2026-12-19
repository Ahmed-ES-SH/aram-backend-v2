<?php

namespace App\Http\Requests\Billing;

use App\Http\Requests\BaseFormRequest;

class StoreWithdrawRequest extends BaseFormRequest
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
            'amount' => 'required|numeric|min:1',
            'bank_number' => 'required|string|max:255',
            // e.g. bank, paypal
            'method' => 'required|string|max:50',
            'details' => 'nullable',
        ];
    }
}
