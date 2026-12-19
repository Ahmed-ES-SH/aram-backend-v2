<?php

namespace App\Http\Requests\Billing;

use App\Http\Requests\BaseFormRequest;
use App\Support\Auth\AccountAccess;

/**
 * Picks the account a wallet or transaction list is read for. With no fields, the signed-in
 * account is used.
 */
class AccountQueryRequest extends BaseFormRequest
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
            'user_id' => 'required_with:type|integer',
            'type' => 'required_with:user_id|in:user,organization',
        ];
    }

    /**
     * @return array{0: string, 1: int} The account type and id.
     */
    public function account(): array
    {
        if ($this->filled('user_id')) {
            return [(string) $this->input('type'), (int) $this->input('user_id')];
        }

        return [(string) AccountAccess::type($this->user()), (int) $this->user()->id];
    }
}
