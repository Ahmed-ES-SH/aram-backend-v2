<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

class DistributeCouponRequest extends BaseFormRequest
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
            'user_id' => 'required|integer|exists:users,id',
            'usage_limit' => 'nullable|integer|min:1',
        ];
    }
}
