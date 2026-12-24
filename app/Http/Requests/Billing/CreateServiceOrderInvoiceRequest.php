<?php

namespace App\Http\Requests\Billing;

use Illuminate\Foundation\Http\FormRequest;

class CreateServiceOrderInvoiceRequest extends FormRequest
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
            'order_id' => 'required|integer|exists:service_orders,id',
            'total_invoice' => 'required|numeric|min:0',
            'before_discount' => 'nullable|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'ref_code' => 'nullable|exists:promoters,referral_code',
            'invoice_type' => 'required|in:service,deal_service',
            'tax_amount' => 'nullable|numeric|min:0',
        ];
    }
}
