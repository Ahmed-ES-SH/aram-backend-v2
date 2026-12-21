<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ExchangeGoogleSignInCodeRequest extends FormRequest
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
            /** The `code` from the Google sign-in redirect. It works once, for two minutes. */
            'code' => ['required', 'string', 'max:255'],
            /** A name for this device in the list of signed-in devices, such as "Chrome on Windows". */
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }
}
