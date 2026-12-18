<?php

namespace App\Http\Requests\Users;

use App\Support\Auth\AccountAccess;
use Illuminate\Foundation\Http\FormRequest;

class CheckUserPasswordRequest extends FormRequest
{
    /**
     * Only the user themselves may check their own password.
     */
    public function authorize(): bool
    {
        return AccountAccess::owns($this->user(), 'user', $this->route('id'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string'],
        ];
    }
}
