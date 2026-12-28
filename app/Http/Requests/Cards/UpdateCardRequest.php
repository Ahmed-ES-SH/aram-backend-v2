<?php

namespace App\Http\Requests\Cards;

use App\Http\Requests\Cards\Concerns\ReadsCardLists;
use App\Models\Card;
use App\Support\Helpers\UploadRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCardRequest extends FormRequest
{
    use ReadsCardLists;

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
            'title' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|required|string',
            'price_before_discount' => 'nullable|numeric|min:0|max:'.Card::MAX_PRICE,
            'price' => 'sometimes|required|numeric|min:0|max:'.Card::MAX_PRICE,
            'duration' => 'sometimes|required|integer|min:1',
            'image' => UploadRules::newImage($this->input('image'), 'sometimes'),
            'active' => 'sometimes|required|boolean',
            'order' => 'nullable|integer|min:0|max:2147483647',
            'category_id' => 'sometimes|required|exists:card_categories,id',
            // Multipart forms send these two lists as JSON strings; prepareForValidation decodes them.
            'benefits' => 'sometimes|array',
            'benefits.*.title' => 'required|string',
            'keywords' => 'sometimes|array',
            'keywords.*.id' => 'required|integer|exists:keywords,id',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->prepareCardLists();
    }

    public function messages(): array
    {
        return [
            'title.required' => 'حقل العنوان مطلوب.',
            'description.required' => 'حقل الوصف مطلوب.',
            'price_before_discount.numeric' => 'السعر قبل الخصم يجب أن يكون رقم.',
            'price.required' => 'السعر مطلوب.',
            'price.numeric' => 'السعر يجب أن يكون رقم.',
            'duration.required' => 'مدة البطاقة مطلوبة.',
            'duration.integer' => 'المدة يجب أن تكون رقم صحيح.',
            'image.image' => 'الملف يجب أن يكون صورة.',
            'image.mimes' => 'يجب أن تكون الصورة بصيغة jpg أو jpeg أو png أو webp.',
            'active.required' => 'حالة البطاقة مطلوبة.',
            'active.boolean' => 'حالة البطاقة يجب أن تكون true أو false.',
            'category_id.required' => 'القسم مطلوب.',
            'category_id.exists' => 'القسم غير موجود.',
        ];
    }
}
