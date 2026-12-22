<?php

namespace App\Http\Requests\Concerns;

use App\Support\Auth\AccountAccess;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Asks an account for its current password before it changes its own email or password,
 * so a stolen token alone cannot take the account over for good. An admin changing
 * another account is not asked, because the admin does not know that password.
 */
trait ConfirmsCurrentPassword
{
    /**
     * Rules for `current_password` on a request that edits $account.
     *
     * @return array<int, mixed>
     */
    protected function currentPasswordRules(?Model $account): array
    {
        if ($account === null || ! $this->editsOwnAccount($account)) {
            return ['exclude'];
        }

        return [
            Rule::requiredIf(fn (): bool => $this->changesSignInDetails($account)),
            'nullable',
            'string',
            function (string $attribute, mixed $value, Closure $fail) use ($account): void {
                if ($value !== null && ! Hash::check((string) $value, $account->password)) {
                    $fail('The current password is incorrect.');
                }
            },
        ];
    }

    private function editsOwnAccount(Model $account): bool
    {
        return AccountAccess::owns($this->user(), (string) AccountAccess::type($account), $account->getKey());
    }

    private function changesSignInDetails(Model $account): bool
    {
        $newEmail = $this->input('email');

        return $this->filled('password')
            || (is_string($newEmail) && $newEmail !== '' && strcasecmp($newEmail, (string) $account->email) !== 0);
    }
}
