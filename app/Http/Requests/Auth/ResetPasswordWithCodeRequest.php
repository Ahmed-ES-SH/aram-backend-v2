<?php

namespace App\Http\Requests\Auth;

class ResetPasswordWithCodeRequest extends VerifyPasswordResetCodeRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ];
    }
}
