<?php

namespace App\Http\Requests\Messaging;

use App\Http\Requests\BaseFormRequest;

class ListConversationMessagesRequest extends BaseFormRequest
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
            // Return the messages sent before this message id. The newest messages when left out.
            'before_id' => 'nullable|integer|min:1',
            // How many messages to return, 1 to 100. 50 when left out.
            'limit' => 'nullable|integer|min:1|max:100',
        ];
    }
}
