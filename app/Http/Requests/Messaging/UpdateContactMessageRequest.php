<?php

namespace App\Http\Requests\Messaging;

use App\Http\Requests\BaseFormRequest;

class UpdateContactMessageRequest extends BaseFormRequest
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
            'status' => 'required|in:pending,under_review,resolved',
        ];
    }
}
