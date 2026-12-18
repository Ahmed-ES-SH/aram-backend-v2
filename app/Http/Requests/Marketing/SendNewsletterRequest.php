<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

class SendNewsletterRequest extends BaseFormRequest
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
            // Recipient addresses, sent as an array or a JSON string.
            'emails' => 'required|array|min:1',
            'emails.*' => 'required|email',
        ];
    }

    protected function prepareForValidation(): void
    {
        // Multipart clients send arrays as JSON strings.
        foreach (['emails'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => json_decode($this->input($field), true)]);
            }
        }
    }
}
