<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

class SendCouponRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'coupon_id' => 'required|integer|exists:coupons,id',
            // Lists of objects with an id, sent as arrays or JSON strings.
            'users' => 'nullable|array',
            'users.*.id' => 'required|integer|exists:users,id',
            'organizations' => 'nullable|array',
            'organizations.*.id' => 'required|integer|exists:organizations,id',
            'usage_limit' => 'nullable|integer|min:1',
        ];
    }

    protected function prepareForValidation(): void
    {
        // Multipart clients send arrays as JSON strings.
        foreach (['users', 'organizations'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => json_decode($this->input($field), true)]);
            }
        }
    }
}
