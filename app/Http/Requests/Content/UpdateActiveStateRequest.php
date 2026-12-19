<?php

namespace App\Http\Requests\Content;

use App\Http\Requests\BaseFormRequest;

/**
 * Turns a category, sub-category or service category on or off.
 */
class UpdateActiveStateRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'is_active' => 'required|boolean',
        ];
    }
}
