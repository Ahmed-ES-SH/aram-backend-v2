<?php

namespace App\Http\Requests\Messaging;

use App\Http\Requests\BaseFormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;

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
        return [
            'recipient_type' => 'required|in:user,organization',
            // The ids of the accounts that get the notification.
            'user_ids' => 'required|array|min:1',
            'user_ids.*' => 'integer',
            'content' => 'required|string',
            // The account shown as the sender. The caller when left out.
            'sender_id' => 'nullable|integer',
            'sender_type' => 'nullable|required_with:sender_id|in:user,organization',
        ];
    }

    /**
     * Check that every recipient exists with one query, instead of one query per id.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $ids = array_unique(array_map('intval', $this->input('user_ids')));
            $table = $this->input('recipient_type') === 'organization' ? 'organizations' : 'users';

            if (DB::table($table)->whereIn('id', $ids)->count() !== count($ids)) {
                $validator->errors()->add('user_ids', 'One or more recipients do not exist.');
            }
        }];
    }
}
