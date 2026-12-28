<?php

namespace App\Http\Requests\Users;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\ConfirmsCurrentPassword;
use App\Http\Requests\Concerns\ConvertsDates;
use App\Models\User;
use App\Support\Auth\AccountAccess;
use App\Support\Helpers\UploadRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class UpdateUserRequest extends BaseFormRequest
{
    use ConfirmsCurrentPassword, ConvertsDates;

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
            'name' => ['sometimes', 'string', 'min:3', 'max:255', $this->uniqueToUser('name')],
            'email' => ['sometimes', 'email', 'max:255', $this->uniqueToUser('email'), 'unique:organizations,email'],
            'password' => 'sometimes|string|min:8',
            'current_password' => $this->currentPasswordRules(User::find($this->route('id'))),
            'image' => UploadRules::newImage($this->input('image')),
            'phone' => ['nullable', 'string', 'regex:/^[0-9]{10,15}$/', $this->uniqueToUser('phone'), 'unique:organizations,phone_number'],
            'country' => 'nullable|string|max:255',
            'gender' => 'sometimes|in:male,female',
            'birth_date' => 'sometimes|date|date_format:Y-m-d',
            'role' => ['sometimes', Rule::in(['user', ...AccountAccess::ADMIN_ROLES])],
            'status' => 'sometimes|in:active,inactive,banned',
            'failed_attempts' => 'sometimes|integer|min:0|max:2147483647',
            // A `timestamp` column ends in January 2038.
            'last_login_at' => 'nullable|date|after:1970-01-01|before:2038-01-19',
            'location' => 'nullable|string',
        ];

        return AccountAccess::isAdmin($this->user())
            ? $rules
            : array_diff_key($rules, array_flip(self::ADMIN_ONLY));
    }

    protected function prepareForValidation(): void
    {
        $this->convertToDate('birth_date');
        $this->convertToUtc('last_login_at');
    }

    /**
     * Unique among users, not counting the one being updated, so a form can send unchanged fields.
     */
    private function uniqueToUser(string $column): Unique
    {
        return Rule::unique('users', $column)->ignore($this->route('id'));
    }
}
