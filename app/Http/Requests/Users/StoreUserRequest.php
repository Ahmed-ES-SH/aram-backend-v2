<?php

namespace App\Http\Requests\Users;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\ConvertsDates;
use App\Models\User;
use App\Support\Auth\AccountAccess;
use App\Support\Auth\IdNumberHash;
use App\Support\Helpers\UploadRules;
use Illuminate\Validation\Rule;

class StoreUserRequest extends BaseFormRequest
{
    use ConvertsDates;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'id_number' => [
                'nullable',
                'string',
                'max:50',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (User::where('id_number_hash', IdNumberHash::of((string) $value))->exists()) {
                        $fail('This ID number is already registered.');
                    }
                },
            ],
            'name' => 'required|string|max:255|unique:users,name',
            // Login looks up users before organizations, so an email or phone that an
            // organization uses would lock that organization out of its own login.
            'email' => 'required|email|max:255|unique:users,email|unique:organizations,email',
            'password' => 'required|string|min:8',
            'image' => 'nullable|'.UploadRules::image(),
            'phone' => 'required|string|regex:/^[0-9]{10,15}$/|unique:users,phone|unique:organizations,phone_number',
            'country' => 'nullable|string|max:255',
            'gender' => 'required|in:male,female',
            'birth_date' => 'required|date|date_format:Y-m-d',
            'device_type' => 'nullable|string',
            'role' => ['sometimes', Rule::in($this->allowedRoles())],
            'location' => 'nullable|string',
            'ref_code' => 'nullable|string',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->convertToDate('birth_date');
    }

    /**
     * /register is public, so anyone could send `role`. Only a signed-in admin may pick
     * one; everyone else can only be `user`, which is also the column default.
     *
     * @return list<string>
     */
    private function allowedRoles(): array
    {
        return AccountAccess::isAdmin($this->user('sanctum')) ? ['user', ...AccountAccess::ADMIN_ROLES] : ['user'];
    }
}
