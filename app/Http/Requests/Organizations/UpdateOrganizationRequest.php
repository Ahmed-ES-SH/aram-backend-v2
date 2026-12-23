<?php

namespace App\Http\Requests\Organizations;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\ConfirmsCurrentPassword;
use App\Models\Organization;
use App\Support\Auth\AccountAccess;
use App\Support\Helpers\UploadRules;
use Illuminate\Validation\Rule;

class UpdateOrganizationRequest extends BaseFormRequest
{
    use ConfirmsCurrentPassword;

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

        $rules = [
            'email' => 'sometimes|required|email|max:255|unique:organizations,email,'.$orgId.'|unique:users,email',
            'password' => 'sometimes|nullable|string|min:8',
            'current_password' => $this->currentPasswordRules(Organization::find($orgId)),
            'title' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|required|string',
            'features' => 'nullable|string',
            'accaptable_message' => 'nullable|string',
            'unaccaptable_message' => 'nullable|string',
            'location' => 'nullable|json',
            'phone_number' => ['sometimes', 'required', 'string', 'max:20', Rule::unique('organizations', 'phone_number')->ignore($orgId), 'unique:users,phone'],
            'confirmation_price' => 'nullable|numeric',
            'confirmation_status' => 'nullable|boolean',
            'open_at' => 'nullable|string',
            'close_at' => 'nullable|string',
            'url' => 'nullable|url',
            'image' => 'nullable|'.UploadRules::image(),
            'logo' => 'nullable|'.UploadRules::image(),
            'email_verified' => 'boolean',
            'email_verification_token' => 'nullable|string',
            'active' => 'boolean',
            'status' => 'in:published,not_published,under_review',
            'number_of_reservations' => 'integer|min:0',
            'order' => 'integer|min:1|unique:organizations,order,'.$orgId,
            'is_signed' => 'boolean',
            'booking_status' => 'boolean',
            'cooperation_file' => 'nullable|string',
            'account_type' => 'string|in:organization',
        ];

        return AccountAccess::isAdmin($this->user())
            ? $rules
            : array_diff_key($rules, array_flip(self::ADMIN_ONLY));
    }

    protected function prepareForValidation()
    {

        if ($this->has('benefits') && is_string($this->benefits)) {
            $this->merge([
                'benefits' => json_decode($this->benefits, true),
            ]);
        }

        if ($this->has('sub_categories') && is_string($this->sub_categories)) {
            $this->merge([
                'sub_categories' => json_decode($this->sub_categories, true),
            ]);
        }

        if ($this->has('categories') && is_string($this->categories)) {
            $this->merge([
                'categories' => json_decode($this->categories, true),
            ]);
        }

        if ($this->has('keywords') && is_string($this->keywords)) {
            $this->merge([
                'keywords' => json_decode($this->keywords, true),
            ]);
        }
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
            'confirmation_price.numeric' => 'سعر التأكيد يجب أن يكون رقم.',
            'status.in' => 'الحالة يجب أن تكون published أو not_published أو under_review.',
            'rateing.max' => 'التقييم يجب ألا يزيد عن 5.',
            'category_id.required' => 'التصنيف مطلوب.',
            'category_id.exists' => 'التصنيف غير موجود.',
        ];
    }
}
