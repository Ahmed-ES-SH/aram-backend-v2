<?php

namespace App\Http\Requests\Billing;

use App\Http\Requests\BaseFormRequest;
use App\Models\Invoice;
use Illuminate\Validation\Rule;

class ListInvoicesRequest extends BaseFormRequest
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
            'status' => ['nullable', Rule::in(Invoice::STATUSES)],
            'invoice_type' => ['nullable', Rule::in(Invoice::TYPES)],
        ];
    }
}
