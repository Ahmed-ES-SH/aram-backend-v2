<?php

namespace App\Http\Requests\Messaging;

use App\Http\Requests\BaseFormRequest;
use App\Models\Message;

class StoreMessageRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The sender is the caller and the receiver is the conversation's other participant,
     * so any sender or receiver fields in the request are ignored.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'conversation_id' => 'required|integer|exists:conversations,id',
            'message' => 'nullable|string|max:'.Message::MAX_LENGTH,
            'message_type' => 'required|in:text,pdf,image,audio',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,mp3,webm,pdf,docx|max:21960',
        ];
    }
}
