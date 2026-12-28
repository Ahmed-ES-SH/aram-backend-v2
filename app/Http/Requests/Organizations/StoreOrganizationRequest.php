<?php

namespace App\Http\Requests\Organizations;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Organizations\Concerns\ReadsOrganizationFields;
use App\Services\Auth\AccountLoginService;
use App\Support\Helpers\UploadRules;

class StoreOrganizationRequest extends BaseFormRequest
{
    use ReadsOrganizationFields;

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
            'email' => 'required|email|max:255|unique:organizations,email|unique:users,email',
            'password' => 'required|min:8',
            'title' => 'required|string|max:255|unique:organizations,title',
            'description' => 'required|string',
            'accaptable_message' => 'nullable|string',
            'unaccaptable_message' => 'nullable|string',
            'location' => 'nullable|json',
            'phone_number' => ['nullable', 'string', 'regex:'.AccountLoginService::PHONE_PATTERN, 'unique:organizations,phone_number', 'unique:users,phone'],
            'confirmation_price' => 'nullable|numeric',
            'confirmation_status' => 'required|boolean',
            'open_at' => 'required|date_format:H:i',
            'close_at' => 'required|date_format:H:i',
            'url' => 'nullable|url',
            'image' => 'required|'.UploadRules::image(),
            'logo' => 'required|'.UploadRules::image(),
            'email_verified' => 'boolean',
            'email_verification_token' => 'nullable|string',
            'active' => 'nullable|boolean',
            'status' => 'in:published,not_published,under_review',
            'number_of_reservations' => 'integer|min:0',
            'order' => 'integer|min:1',
            'booking_status' => 'required|boolean',
            'account_type' => 'string|in:organization',
            'benefits' => 'nullable|array',
            'benefits.*.title' => 'required|string|max:255',
            'keywords' => 'nullable|array',
            'keywords.*' => 'integer|exists:keywords,id',
            'categories' => 'nullable|array',
            'categories.*' => 'integer|exists:categories,id',
            'sub_categories' => 'nullable|array',
            'sub_categories.*' => 'integer|exists:sub_categories,id',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->decodeJsonFields('benefits', 'sub_categories', 'categories', 'keywords');
        $this->replaceKeywordsWithIds();
        $this->dropSecondsFrom('open_at', 'close_at');
    }

    public function messages(): array
    {
        return [
            'email.required' => 'البريد الإلكتروني مطلوب.',
            'email.email' => 'يجب إدخال بريد إلكتروني صحيح.',
            'email.unique' => 'البريد الإلكتروني مستخدم من قبل.',
            'password.required' => 'كلمة المرور مطلوبة.',
            'image.required' => 'صورة الغلاف مطلوبة.',
            'logo.required' => ' شعار المركز مطلوب.',
            'active.required' => 'الرجاء تحديد أحد الإختيارات',
            'booking_status.required' => 'الرجاء تحديد أحد الإختيارات',
            'confirmation_status.required' => 'الرجاء تحديد أحد الإختيارات',
            'password.min' => 'يجب أن تكون كلمة المرور على الأقل 8 أحرف.',
            'title.required' => 'اسم المؤسسة مطلوب.',
            'description.required' => 'الوصف مطلوب.',
            'phone_number.required' => 'رقم الهاتف مطلوب.',
            'phone_number.regex' => 'رقم الهاتف يجب أن يتكون من 8 إلى 15 رقمًا، ويمكن أن يبدأ بعلامة +.',
            'confirmation_price.numeric' => 'سعر التأكيد يجب أن يكون رقم.',
            'status.in' => 'الحالة يجب أن تكون published أو not_published أو under_review.',
            'category_id.required' => 'التصنيف مطلوب.',
            'open_at.required' => 'موعد بدء عمل المركز مطلوب.',
            'close_at.required' => 'موعد غلق المركز  مطلوب.',
            'category_id.exists' => 'التصنيف غير موجود.',
        ];
    }
}
