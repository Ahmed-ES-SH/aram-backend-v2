<?php

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFamilyMemberRequest extends FormRequest
{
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
            'family_member_id' => ['required', 'integer', Rule::notIn([$this->user()?->id]), 'exists:users,id'],
            'relationship' => 'nullable|string|max:50',
        ];
    }

    /**
     * Custom messages.
     */
    public function messages(): array
    {
        return [
            'family_member_id.required' => __('family.member_required'),
            'family_member_id.not_in' => __('family.not_yourself'),
            'family_member_id.exists' => __('family.member_missing'),
            'relationship.max' => __('family.relationship_too_long'),
        ];
    }
}
