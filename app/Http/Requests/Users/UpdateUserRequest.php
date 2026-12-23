<?php

namespace App\Http\Requests\Users;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\ConfirmsCurrentPassword;
use App\Models\User;
use App\Support\Auth\AccountAccess;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends BaseFormRequest
{
    use ConfirmsCurrentPassword;

    /** Fields only an admin may change. */
    private const ADMIN_ONLY = ['role', 'status', 'failed_attempts', 'last_login_at'];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return AccountAccess::canManage($this->user(), 'user', $this->route('id'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'name' => 'sometimes|unique:users,name|min:3',
            'email' => 'sometimes|email|unique:users,email|unique:organizations,email',
            'password' => 'sometimes|string|min:8',
            'current_password' => $this->currentPasswordRules(User::find($this->route('id'))),
            'image' => 'nullable|file|image|max:4096',
            'phone' => ['nullable', 'string', 'regex:/^[0-9]{10,15}$/', Rule::unique('users', 'phone')->ignore($this->route('id')), 'unique:organizations,phone_number'],
            'country' => 'nullable|string',
            'gender' => 'sometimes|in:male,female',
            'birth_date' => 'sometimes|date',
            'role' => 'sometimes|in:admin,user',
            'status' => 'sometimes|in:active,inactive,banned',
            'failed_attempts' => 'sometimes',
            'last_login_at' => 'sometimes',
            'is_signed' => 'sometimes',
            'location' => 'nullable|string',
        ];

        return AccountAccess::isAdmin($this->user())
            ? $rules
            : array_diff_key($rules, array_flip(self::ADMIN_ONLY));
    }
}
