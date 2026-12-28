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
    /** A phone number that can sign in; a phone saved in another form cannot. */
    public const PHONE_PATTERN = '/^\+?[0-9]{8,15}$/';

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

        if ($account === null) {
            return null;
        }

        if (! Hash::check($password, $account->password)) {
            $account->increment('failed_attempts');

            return null;
        }

        return $account;
    }

    /**
     * Banned and inactive users may not sign in. Organizations have no such status.
     */
    public function isDisabled(User|Organization $account): bool
    {
        return $account instanceof User && $account->status !== User::ACTIVE_STATUS;
    }

    public function recordSignIn(User|Organization $account): void
    {
        $account->forceFill(['failed_attempts' => 0, 'last_login_at' => now()])->save();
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
            ->get()
            ->each(fn (Notification $notification) => $notification->sender?->setVisible(AccountAccess::PUBLIC_FIELDS));
    }

    /**
     * The account type the API and the notifications table use: "user" or "organization".
     */
    public static function accountType(User|Organization $account): string
    {
        return (string) AccountAccess::type($account);
    }

    /**
     * The account an email belongs to. Users come before organizations, as they do at sign-in.
     */
    public static function accountByEmail(string $email): User|Organization|null
    {
        return User::where('email', $email)->first() ?? Organization::where('email', $email)->first();
    }

    private function findAccount(string $login): User|Organization|null
    {
        if (filter_var($login, FILTER_VALIDATE_EMAIL) !== false) {
            return self::accountByEmail($login);
        }

        return User::where('phone', $login)->first()
            ?? Organization::where('phone_number', $login)->first();
    }
}
