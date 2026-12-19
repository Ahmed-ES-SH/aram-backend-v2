<?php

namespace App\Http\Requests\Billing;

/**
 * The old wallet URLs send the account in the body instead of the path.
 */
class LegacyAdjustWalletRequest extends AdjustWalletRequest
{
    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'user_id' => 'required|integer',
            'type' => 'required|in:user,organization',
        ];
    }
}
