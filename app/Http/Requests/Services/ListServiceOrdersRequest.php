<?php

namespace App\Http\Requests\Services;

use App\Http\Requests\BaseFormRequest;

/**
 * Filters and sorting for the admin list of service orders.
 */
class ListServiceOrdersRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => 'nullable|string|max:50',
            'payment_status' => 'nullable|string|max:50',
            'subscription_status' => 'nullable|string|max:50',
            // 1 for orders an admin prices, 0 for orders bought at checkout.
            'order_type' => 'nullable|in:0,1',
            'service_id' => 'nullable|integer',
            'user_id' => 'nullable|integer',
            'user_type' => 'nullable|in:user,organization',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
            'sort_by' => 'nullable|in:id,created_at,updated_at,status,payment_status,price_after_deal',
            'sort_order' => 'nullable|in:asc,desc',
        ];
    }
}
