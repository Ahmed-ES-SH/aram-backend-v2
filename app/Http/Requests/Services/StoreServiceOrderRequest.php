<?php

namespace App\Http\Requests\Services;

use App\Http\Requests\Concerns\DecodesJsonFields;
use App\Support\Helpers\UploadRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServiceOrderRequest extends FormRequest
{
    use DecodesJsonFields;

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
            'files' => 'nullable|array|max:'.UploadRules::MAX_ORDER_FILES,
            'files.*' => UploadRules::document(),
            // Only a published service that is priced per order. The others are bought at checkout.
            'service_id' => ['required', Rule::exists('service_pages', 'id')->where('status', 'active')->where('payment_type', 'after_deal')],
            'invoice_type' => 'nullable|string',
            // An object, or the same object as a JSON string in a multipart form.
            'metadata' => 'required|array',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->decodeJsonFields('metadata');
    }

    public function messages(): array
    {
        return [
            'service_id.exists' => __('services.not_orderable'),
        ];
    }
}
