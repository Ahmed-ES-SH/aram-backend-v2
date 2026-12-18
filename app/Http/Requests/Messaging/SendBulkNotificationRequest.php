<?php

namespace App\Http\Requests\Messaging;

use App\Http\Requests\BaseFormRequest;

class SendBulkNotificationRequest extends BaseFormRequest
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
        $table = $this->input('recipient_type') === 'organization' ? 'organizations' : 'users';

        return [
            'recipient_type' => 'required|in:user,organization',
            // The ids of the accounts that get the notification.
            'user_ids' => 'required|array|min:1',
            'user_ids.*' => "integer|exists:{$table},id",
            'content' => 'required|string',
            // The account shown as the sender. The caller when left out.
            'sender_id' => 'nullable|integer',
            'sender_type' => 'nullable|required_with:sender_id|in:user,organization',
        ];
    }
}
