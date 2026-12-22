<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class AccountLoginRequest extends FormRequest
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
            /** The account's email address or phone number, such as +96891234567. */
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            /** A name for this device in the list of signed-in devices, such as "Chrome on Windows". */
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }
}
