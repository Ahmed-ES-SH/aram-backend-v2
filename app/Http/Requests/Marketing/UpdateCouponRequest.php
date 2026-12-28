<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\ConvertsDates;
use App\Models\Coupon;
use App\Support\Helpers\UploadRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateCouponRequest extends BaseFormRequest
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
        /** @var Coupon|null $coupon */
        $coupon = $this->route('coupon');
        // Either date can be changed alone; the other one is then the saved one, if there is one.
        $start = $this->has('start_date') ? 'start_date' : $coupon?->start_date;
        $end = $this->has('end_date') ? 'end_date' : $coupon?->end_date;

        return [
            'code' => ['sometimes', 'string', 'max:50', Rule::unique('coupons', 'code')->ignore($coupon)],
            'title' => 'sometimes|string|max:255',
            'description' => 'sometimes|string',
            'image' => UploadRules::newImage($this->input('image')),
            'type' => 'sometimes|in:user,organization,general',
            'benefit_type' => 'sometimes|in:percentage,fixed,free_card',
            'discount_value' => 'nullable|numeric|min:0|max:'.Coupon::MAX_DISCOUNT_VALUE,
            'start_date' => ['sometimes', 'date', ...($end ? ['before_or_equal:'.$end] : [])],
            'end_date' => ['sometimes', 'date', ...($start ? ['after_or_equal:'.$start] : [])],
            'category_id' => 'sometimes|required|integer|exists:categories,id',
            'usage_limit' => 'nullable|integer|min:1|max:2147483647',
            'status' => 'sometimes|in:active,inactive,expired',
            // Replaces the coupon's sub-categories when given.
            'sub_categories' => 'sometimes|array',
            'sub_categories.*' => 'integer|exists:sub_categories,id',
        ];
    }

    /**
     * Refuse a percentage over 100, whichever of the two fields makes it one. A coupon already
     * saved like that can still have its other fields changed.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            /** @var Coupon $coupon */
            $coupon = $this->route('coupon');
            $type = $this->input('benefit_type', $coupon->benefit_type);
            $value = $this->input('discount_value', $coupon->discount_value);
            $isUnchanged = $type === $coupon->benefit_type && $value == $coupon->discount_value;

            if ($validator->errors()->isEmpty() && ! $isUnchanged && $value > Coupon::maxDiscount($type)) {
                $validator->errors()->add('discount_value', __('validation.max.numeric', ['attribute' => 'discount value', 'max' => Coupon::maxDiscount($type)]));
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        $this->convertToUtc('start_date', 'end_date');

        // Multipart clients send arrays as JSON strings.
        if (is_string($this->input('sub_categories'))) {
            $this->merge(['sub_categories' => json_decode($this->input('sub_categories'), true)]);
        }
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Coupon code is required.',
            'code.unique' => 'This coupon code is already taken.',
            'title.required' => 'Coupon title is required.',
            'description.required' => 'Coupon description is required.',
            'type.in' => 'Coupon type must be either user, organization, or general.',
            'benefit_type.in' => 'Benefit type must be one of: percentage, fixed, free_card.',
            'discount_value.numeric' => 'Discount value must be numeric.',
            'start_date.before_or_equal' => 'Start date must be before or equal to end date.',
            'end_date.after_or_equal' => 'End date must be after or equal to start date.',
            'category_id.exists' => 'Selected category does not exist.',
            'status.in' => 'Status must be active, inactive, or expired.',
        ];
    }
}
