<?php

namespace App\Http\Requests\Organizations;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\ConvertsDates;
use App\Http\Requests\Concerns\DecodesJsonFields;
use App\Models\Offer;
use App\Support\Auth\AccountAccess;
use App\Support\Helpers\UploadRules;

class StoreOfferRequest extends BaseFormRequest
{
    use ConvertsDates, DecodesJsonFields;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return AccountAccess::canManage($this->user(), 'organization', (int) $this->input('organization_id'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'image' => 'nullable|'.UploadRules::image(),
            'discount_type' => 'required|in:percentage,fixed',
            'discount_value' => 'required|numeric|min:0|max:'.Offer::MAX_DISCOUNT_VALUE,
            'usage_limit' => 'nullable|integer|min:1',
            'number_of_uses' => 'sometimes|integer|min:0',
            'start_date' => 'required|date|date_format:Y-m-d|after_or_equal:'.Offer::today(),
            'end_date' => 'required|date|date_format:Y-m-d|after_or_equal:start_date',
            'status' => 'sometimes|in:waiting,active,expired',
            'organization_id' => 'required|exists:organizations,id',
            'category_id' => 'required|exists:categories,id',
            'categories' => 'required|array',
            'categories.*' => 'integer|exists:categories,id',
            'code' => 'nullable|string|max:50|unique:offers,code',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->decodeJsonFields('categories');
        $this->convertToDate('start_date', 'end_date');
    }

    public function messages(): array
    {
        return [
            'title.required' => 'عنوان العرض مطلوب',
            'discount_type.required' => 'نوع الخصم مطلوب',
            'discount_value.required' => 'قيمة الخصم مطلوبة',
            'start_date.required' => 'تاريخ بداية العرض مطلوب',
            'end_date.required' => 'تاريخ نهاية العرض مطلوب',
            'end_date.after_or_equal' => 'تاريخ النهاية يجب أن يكون بعد أو يساوي تاريخ البداية',
            'category_id.required' => 'الفئة مطلوبة',
        ];
    }
}
