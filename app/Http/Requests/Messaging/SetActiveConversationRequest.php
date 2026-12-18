<?php

namespace App\Http\Requests\Messaging;

use App\Http\Requests\BaseFormRequest;

class SetActiveConversationRequest extends BaseFormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'conversation_id' => 'required|integer|exists:conversations,id',
        ];
    }
}
