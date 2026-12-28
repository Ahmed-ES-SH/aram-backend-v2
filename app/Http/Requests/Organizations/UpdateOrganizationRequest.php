<?php

namespace App\Http\Requests\Organizations;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\ConfirmsCurrentPassword;
use App\Http\Requests\Organizations\Concerns\ReadsOrganizationFields;
use App\Models\Organization;
use App\Services\Auth\AccountLoginService;
use App\Support\Auth\AccountAccess;
use App\Support\Helpers\UploadRules;
use Illuminate\Validation\Rule;

class UpdateOrganizationRequest extends BaseFormRequest
{
    use ConfirmsCurrentPassword, ReadsOrganizationFields;

    /** Fields only an admin may change. */
    private const ADMIN_ONLY = [
        'email_verified', 'email_verification_token', 'active',
        'status', 'number_of_reservations', 'order', 'account_type',
    ];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $organization = $this->route('organization');

        return AccountAccess::canManage($this->user(), 'organization', (int) ($organization->id ?? $organization));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $organization = $this->route('organization');
        $orgId = (int) ($organization->id ?? $organization);

        $current = Organization::find($orgId);
        // A value saved before its format rule may not match it, and must not block changes to other fields.
        $formatOf = fn (string $field, string $rule): array => $this->input($field) === $current?->{$field} ? [] : [$rule];

        $rules = [
            'email' => 'sometimes|required|email|max:255|unique:organizations,email,'.$orgId.'|unique:users,email',
            'password' => 'sometimes|nullable|string|min:8',
            'current_password' => $this->currentPasswordRules($current),
            'title' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('organizations', 'title')->ignore($orgId)],
            'description' => 'sometimes|required|string',
            'accaptable_message' => 'nullable|string',
            'unaccaptable_message' => 'nullable|string',
            'location' => 'nullable|json',
            'phone_number' => ['sometimes', 'required', 'string', 'max:20', ...$formatOf('phone_number', 'regex:'.AccountLoginService::PHONE_PATTERN), Rule::unique('organizations', 'phone_number')->ignore($orgId), 'unique:users,phone'],
            'confirmation_price' => 'nullable|numeric',
            'confirmation_status' => 'nullable|boolean',
            'open_at' => ['nullable', 'string', ...$formatOf('open_at', 'date_format:H:i')],
            'close_at' => ['nullable', 'string', ...$formatOf('close_at', 'date_format:H:i')],
            'url' => 'nullable|url',
            'image' => UploadRules::newImage($this->input('image')),
            'logo' => UploadRules::newImage($this->input('logo')),
            'email_verified' => 'boolean',
            'email_verification_token' => 'nullable|string',
            'active' => 'boolean',
            'status' => 'in:published,not_published,under_review',
            'number_of_reservations' => 'integer|min:0',
            'order' => 'integer|min:1|unique:organizations,order,'.$orgId,
            'booking_status' => 'boolean',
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

        return AccountAccess::isAdmin($this->user())
            ? $rules
            : array_diff_key($rules, array_flip(self::ADMIN_ONLY));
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
            'password.min' => 'يجب أن تكون كلمة المرور على الأقل 8 أحرف.',
            'title.required' => 'اسم المؤسسة مطلوب.',
            'description.required' => 'الوصف مطلوب.',
            'phone_number.required' => 'رقم الهاتف مطلوب.',
            'phone_number.regex' => 'رقم الهاتف يجب أن يتكون من 8 إلى 15 رقمًا، ويمكن أن يبدأ بعلامة +.',
            'confirmation_price.numeric' => 'سعر التأكيد يجب أن يكون رقم.',
            'status.in' => 'الحالة يجب أن تكون published أو not_published أو under_review.',
            'category_id.required' => 'التصنيف مطلوب.',
            'category_id.exists' => 'التصنيف غير موجود.',
        ];
    }
}
