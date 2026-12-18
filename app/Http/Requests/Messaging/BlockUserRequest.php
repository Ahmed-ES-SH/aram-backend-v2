<?php

namespace App\Http\Requests\Messaging;

use App\Http\Requests\BaseFormRequest;

class BlockUserRequest extends BaseFormRequest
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
            'blocked_user' => 'required|integer|exists:users,id',
        ];
    }
}
