<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\ConvertsDates;
use App\Models\Coupon;
use App\Support\Helpers\UploadRules;

class StoreCouponRequest extends BaseFormRequest
{
    use ConvertsDates;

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
            'code' => 'required|string|max:50|unique:coupons,code',
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'image' => 'nullable|'.UploadRules::image(),
            'type' => 'required|in:user,organization,general',
            'benefit_type' => 'required|in:percentage,fixed,free_card',
            'discount_value' => 'nullable|numeric|min:0|max:'.Coupon::maxDiscount($this->input('benefit_type')),
            'start_date' => 'required|date|before_or_equal:end_date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'category_id' => 'required|exists:categories,id',
            'usage_limit' => 'nullable|integer|min:1|max:2147483647',
            'status' => 'required|in:active,inactive,expired',
            'sub_categories' => 'sometimes|array',
            'sub_categories.*' => 'integer|exists:sub_categories,id',
            // Lists of objects with an id, sent as arrays or JSON strings.
            'organizations' => 'sometimes|array',
            'organizations.*.id' => 'required|integer|exists:organizations,id',
            'users' => 'sometimes|array',
            'users.*.id' => 'required|integer|exists:users,id',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->convertToUtc('start_date', 'end_date');

        // Multipart clients send arrays as JSON strings.
        foreach (['sub_categories', 'users', 'organizations'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => json_decode($this->input($field), true)]);
            }
        }
    }

    public function messages(): array
    {
        return __('coupons.validation');
    }
}
