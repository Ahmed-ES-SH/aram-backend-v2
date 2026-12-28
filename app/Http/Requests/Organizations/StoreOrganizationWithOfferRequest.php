<?php

namespace App\Http\Requests\Organizations;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\ConvertsDates;
use App\Http\Requests\Organizations\Concerns\ReadsOrganizationFields;
use App\Models\Offer;
use App\Services\Auth\AccountLoginService;
use App\Support\Helpers\UploadRules;

class StoreOrganizationWithOfferRequest extends BaseFormRequest
{
    use ConvertsDates, ReadsOrganizationFields;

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
            // Organization fields
            'email' => 'required|email|unique:organizations,email|unique:users,email',
            'password' => 'required|string|min:8',
            'title' => 'required|string|max:255|unique:organizations,title',
            'description' => 'required|string',
            'phone_number' => ['required', 'string', 'regex:'.AccountLoginService::PHONE_PATTERN, 'unique:organizations,phone_number', 'unique:users,phone'],
            'open_at' => 'required|date_format:H:i',
            'close_at' => 'required|date_format:H:i',
            'confirmation_price' => 'required|numeric|min:0',
            'confirmation_status' => 'required|boolean',
            'booking_status' => 'required|boolean',
            'image' => 'required|'.UploadRules::image(),
            'logo' => 'required|'.UploadRules::image(),
            'category_id' => 'nullable',
            'categories' => 'required|array',
            'categories.*' => 'integer|exists:categories,id',
            'subcategories' => 'required|array',
            'subcategories.*' => 'integer|exists:sub_categories,id',
            'device_type' => 'nullable|string',
            'keywords' => 'nullable|array',
            'keywords.*' => 'integer|exists:keywords,id',

            // Offer fields
            'offer.title' => 'required|string|max:255',
            'offer.description' => 'required|string',
            'offer.discount_type' => 'required|in:percentage,fixed',
            'offer.discount_value' => 'required|numeric|min:0|max:'.Offer::MAX_DISCOUNT_VALUE,
            'offer.start_date' => 'required|date|date_format:Y-m-d',
            'offer.end_date' => 'required|date|date_format:Y-m-d|after:offer.start_date',
            'offer.code' => 'required|string|max:255|unique:offers,code',
            'offer.category_id' => 'required|integer|exists:categories,id',
            'offer.categories' => 'required|array',
            'offer.categories.*' => 'integer|exists:categories,id',
            'offer.image' => 'required|'.UploadRules::image(),
            'ref_code' => 'nullable|string',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->decodeJsonFields('benefits', 'subcategories', 'categories', 'keywords');
        $this->replaceKeywordsWithIds();
        $this->convertToDate('offer.start_date', 'offer.end_date');
    }

    public function messages(): array
    {
        return [
            // Organization messages
            'email.required' => 'البريد الإلكتروني مطلوب',
            'email.email' => 'صيغة البريد الإلكتروني غير صحيحة',
            'email.unique' => 'هذا البريد الإلكتروني مستخدم بالفعل',
            'password.required' => 'كلمة المرور مطلوبة',
            'password.min' => 'كلمة المرور يجب أن تحتوي على 8 أحرف على الأقل',
            'title.required' => 'اسم المركز مطلوب',
            'description.required' => 'الوصف مطلوب',
            'phone_number.regex' => 'رقم الهاتف يجب أن يتكون من 8 إلى 15 رقمًا، ويمكن أن يبدأ بعلامة +.',
            'open_at.required' => 'وقت الفتح مطلوب',
            'close_at.required' => 'وقت الإغلاق مطلوب',
            'confirmation_price.required' => 'سعر التأكيد مطلوب',
            'confirmation_status.required' => 'حالة التأكيد مطلوبة',
            'booking_status.required' => 'حالة الحجز مطلوبة',
            'image.required' => 'الصورة مطلوبة',
            'logo.required' => 'اللوجو مطلوب',

            // Offer messages
            'offer.title.required' => 'عنوان العرض مطلوب',
            'offer.description.required' => 'وصف العرض مطلوب',
            'offer.discount_type.required' => 'نوع الخصم مطلوب',
            'offer.discount_type.in' => 'نوع الخصم يجب أن يكون percentage أو fixed',
            'offer.discount_value.required' => 'قيمة الخصم مطلوبة',
            'offer.discount_value.numeric' => 'قيمة الخصم يجب أن تكون رقم',
            'offer.discount_value.min' => 'قيمة الخصم يجب أن تكون أكبر من 0',
            'offer.start_date.required' => 'تاريخ البداية مطلوب',
            'offer.end_date.required' => 'تاريخ الانتهاء مطلوب',
            'offer.end_date.after' => 'تاريخ الانتهاء يجب أن يكون بعد تاريخ البداية',
            'offer.code.required' => 'كود العرض مطلوب',
            'offer.category_id.required' => 'التصنيف مطلوب',
            'offer.categories.required' => 'التصنيفات الإضافية مطلوبة',
            'offer.category_id.exists' => 'التصنيف غير موجود',
            'offer.image.required' => 'صورة العرض مطلوبة',
        ];
    }
}
