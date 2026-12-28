<?php

namespace App\Http\Requests\Auth;

use App\Services\Auth\PasswordResetCodeService;
use Illuminate\Foundation\Http\FormRequest;

class VerifyPasswordResetCodeRequest extends FormRequest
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
            // No exists rule: the answer must not tell anyone whether an email is registered.
            'email' => ['required', 'email'],
            /** The 6-digit code from the email. */
            'otp' => ['required', 'string', 'size:'.PasswordResetCodeService::LENGTH],
        ];
    }
}
