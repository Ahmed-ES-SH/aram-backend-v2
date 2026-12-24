<?php

namespace App\Http\Requests\Messaging;

use App\Http\Requests\BaseFormRequest;
use App\Models\Conversation;
use App\Support\Auth\AccountAccess;
use Illuminate\Validation\Rule;

class SendNotificationRequest extends BaseFormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $account = $this->user();

        // Admins may notify any account; anyone else only an account they share an unblocked conversation with.
        return AccountAccess::isAdmin($account)
            || Conversation::openBetween($account, (string) $this->input('recipient_type'), (int) $this->input('recipient_id'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'content' => 'required|string|max:500',
            'recipient_id' => ['required', 'integer', Rule::exists($this->input('recipient_type') === 'organization' ? 'organizations' : 'users', 'id')],
            'recipient_type' => 'required|in:user,organization',
        ];
    }

    public function messages()
    {
        return [
            'content.required' => __('messaging.content_required'),
            'content.string' => __('messaging.content_not_text'),
            'recipient_id.exists' => __('messaging.recipient_not_found'),
        ];
    }
}
