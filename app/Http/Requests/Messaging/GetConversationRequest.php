<?php

namespace App\Http\Requests\Messaging;

use App\Http\Requests\BaseFormRequest;
use App\Support\Auth\AccountAccess;

class GetConversationRequest extends BaseFormRequest
{
    public function authorize()
    {
        return AccountAccess::owns($this->user(), (string) $this->input('participant_type'), (int) $this->input('participant_id'));
    }

    public function rules()
    {
        return [
            'participant_id' => 'required|integer',
            'participant_type' => 'required|string|in:user,organization',
            'conversation_id' => 'required|integer|exists:conversations,id',
        ];
    }
}
