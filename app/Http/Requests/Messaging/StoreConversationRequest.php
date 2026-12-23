<?php

namespace App\Http\Requests\Messaging;

use App\Http\Requests\BaseFormRequest;
use App\Support\Auth\AccountAccess;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class StoreConversationRequest extends BaseFormRequest
{
    public function authorize()
    {
        $account = $this->user();

        return AccountAccess::owns($account, (string) $this->input('participant_one_type'), (int) $this->input('participant_one_id'))
            || AccountAccess::owns($account, (string) $this->input('participant_two_type'), (int) $this->input('participant_two_id'));
    }

    public function rules()
    {
        return [
            'participant_one_id' => ['required', 'integer', $this->existingAccount('participant_one_type')],
            'participant_one_type' => 'required|string|in:user,organization',
            'participant_two_id' => ['required', 'integer', $this->existingAccount('participant_two_type')],
            'participant_two_type' => 'required|string|in:user,organization',
        ];
    }

    /**
     * Both participants must be real accounts of the type given beside them.
     */
    private function existingAccount(string $typeField): Exists
    {
        return Rule::exists($this->input($typeField) === 'organization' ? 'organizations' : 'users', 'id');
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (
                $this->participant_one_id == $this->participant_two_id &&
                $this->participant_one_type == $this->participant_two_type
            ) {
                $validator->errors()->add('participants', 'Participants must be different.');
            }
        });
    }
}
