<?php

namespace App\Http\Requests\Users;

use App\Http\Requests\BaseFormRequest;
use App\Support\Auth\AccountAccess;

/**
 * The user picker for organizations (a center adding its member). Users cannot search each
 * other, and a search needs at least 3 characters.
 */
class LookupUsersRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return AccountAccess::type($this->user()) === 'organization' || AccountAccess::isAdmin($this->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'query' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }
}
