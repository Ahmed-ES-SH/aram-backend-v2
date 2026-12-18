<?php

namespace App\Http\Requests\Messaging;

use App\Http\Requests\BaseFormRequest;

class SendSmsRequest extends BaseFormRequest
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
            // The gateway takes up to 918 characters in one message.
            'message' => 'required|string|max:918',
            'numbers' => 'required|array',
            'numbers.*' => 'string|regex:/^[0-9]+$/',
            // 0 = English, 64 = Arabic.
            'lang' => 'nullable|in:0,64',
            'schedule' => 'nullable|date_format:m/d/Y H:i:s',
            'referenceIds' => 'nullable|string',
        ];
    }
}
