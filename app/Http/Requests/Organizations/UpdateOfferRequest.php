<?php

namespace App\Http\Requests\Organizations;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\ConvertsDates;
use App\Http\Requests\Concerns\DecodesJsonFields;
use App\Models\Offer;
use App\Support\Helpers\UploadRules;
use Illuminate\Validation\Rule;

class UpdateOfferRequest extends BaseFormRequest
{
    use ConvertsDates, DecodesJsonFields;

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
        /** @var Offer|null $offer */
        $offer = $this->route('offer');
        // A form that sends every field back must not fail on an offer that has already started.
        $earliestStart = min($offer?->start_date ?? Offer::today(), Offer::today());
        // Either date can be changed alone; the other one is then the saved one.
        $start = $this->has('start_date') ? 'start_date' : $offer?->start_date;
        $end = $this->has('end_date') ? 'end_date' : $offer?->end_date;

        return [
            'title' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|nullable|string',
            'image' => UploadRules::newImage($this->input('image')),

            'discount_type' => 'sometimes|required|in:percentage,fixed',
            'discount_value' => 'sometimes|required|numeric|min:0|max:'.Offer::MAX_DISCOUNT_VALUE,

            'usage_limit' => 'sometimes|nullable|integer|min:1',
            'number_of_uses' => 'sometimes|integer|min:0',

            'start_date' => ['sometimes', 'required', 'date', 'date_format:Y-m-d', 'after_or_equal:'.$earliestStart, 'before_or_equal:'.$end],
            'end_date' => ['sometimes', 'required', 'date', 'date_format:Y-m-d', 'after_or_equal:'.$start],

            'status' => 'sometimes|in:waiting,active,expired',

            'organization_id' => 'sometimes|nullable|exists:organizations,id',
            'category_id' => 'sometimes|required|exists:categories,id',
            'categories' => 'sometimes|array',
            'categories.*' => 'integer|exists:categories,id',

            'code' => ['sometimes', 'nullable', 'string', 'max:50', Rule::unique('offers', 'code')->ignore($offer)],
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
            'end_date.after_or_equal' => 'تاريخ النهاية يجب أن يكون بعد أو يساوي تاريخ البداية',
            'category_id.required' => 'الفئة مطلوبة',
        ];
    }
}
