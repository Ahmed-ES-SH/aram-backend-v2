<?php

namespace App\Http\Requests\Cards;

use App\Support\Auth\AccountAccess;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Names the account whose bought cards are listed.
 */
class ListOwnedCardsRequest extends FormRequest
{
    /**
     * Only the owner, or an admin, may see an account's cards: each row can hold
     * the card number and its security code.
     */
    public function authorize(): bool
    {
        $type = $this->input('owner_type');
        $id = $this->input('owner_id');

        // Malformed input isn't an access question: let the rules answer it with 422.
        if (! is_string($type) || ! is_numeric($id)) {
            return true;
        }

        return AccountAccess::canManage($this->user(), $type, $id);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'owner_id' => 'required|integer',
            'owner_type' => 'required|in:user,organization',
        ];
    }
}
