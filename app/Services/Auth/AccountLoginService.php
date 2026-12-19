<?php

namespace App\Services\Auth;

use App\Models\Notification;
use App\Models\Organization;
use App\Models\User;
use App\Support\Auth\AccountAccess;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Hash;

/**
 * Signs in users and organizations with one login field (email or phone number).
 */
class AccountLoginService
{
    private const PHONE_PATTERN = '/^\+?[0-9]{8,15}$/';

    public function isValidLogin(string $login): bool
    {
        return filter_var($login, FILTER_VALIDATE_EMAIL) !== false
            || preg_match(self::PHONE_PATTERN, $login) === 1;
    }

    /**
     * The account the credentials belong to, or null when none matches.
     *
     * Users are looked up before organizations, so when a user and an
     * organization share an email or phone number, the user signs in.
     */
    public function attempt(string $login, string $password): User|Organization|null
    {
        $account = $this->findAccount($login);

        if ($account === null || ! Hash::check($password, $account->password)) {
            return null;
        }

        return $account;
    }

    /**
     * Creates a Sanctum token and marks the account as signed in.
     */
    public function issueToken(User|Organization $account): string
    {
        $token = $account->createToken('auth_token')->plainTextToken;

        $account->is_signed = 1;
        $account->save();

        return $token;
    }

    /**
     * @return array{unread_count: int, unread_notifications_count: int}
     */
    public function unreadCounts(User|Organization $account): array
    {
        return [
            'unread_count' => $account->receivedMessages()->where('is_read', false)->count(),
            'unread_notifications_count' => $account->notifications()->where('is_read', false)->count(),
        ];
    }

    public function unreadNotifications(User|Organization $account): Collection
    {
        return Notification::where('recipient_id', $account->id)
            ->where('recipient_type', self::accountType($account))
            ->where('is_read', false)
            ->with('sender')
            ->get();
    }

    /**
     * The account type the API and the notifications table use: "user" or "organization".
     */
    public static function accountType(User|Organization $account): string
    {
        return (string) AccountAccess::type($account);
    }

    private function findAccount(string $login): User|Organization|null
    {
        if (filter_var($login, FILTER_VALIDATE_EMAIL) !== false) {
            return User::where('email', $login)->first()
                ?? Organization::where('email', $login)->first();
        }

        return User::where('phone', $login)->first()
            ?? Organization::where('phone_number', $login)->first();
    }
}
