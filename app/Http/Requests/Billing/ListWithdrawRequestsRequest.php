<?php

namespace App\Http\Requests\Billing;

use App\Http\Requests\BaseFormRequest;

/**
 * Filters for the admin list of withdraw requests.
 */
class ListWithdrawRequestsRequest extends BaseFormRequest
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
            'status' => 'nullable|in:pending,approved,rejected',
            // A user and an organization can share an id, so an id alone names no account.
            'user_id' => 'nullable|integer',
            'account_type' => 'required_with:user_id|nullable|in:user,organization',
        ];
    }
}
