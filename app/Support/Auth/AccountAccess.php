<?php

namespace App\Support\Auth;

use App\Models\Organization;
use App\Models\User;

/**
 * Answers "who is calling and may they touch this account?" for routes that
 * accept both user and organization Sanctum tokens.
 */
final class AccountAccess
{
    /**
     * Roles with admin rights. super_admin is meant to rank above admin later; for now it has
     * the same rights.
     */
    public const ADMIN_ROLES = ['admin', 'super_admin'];

    /**
     * What one account may see of another in a chat or a notification. Users have name and
     * image, organizations title and logo. A notification an organization sends is loaded with
     * its title and logo under the names name and image, so image is needed for both.
     */
    public const PUBLIC_FIELDS = ['id', 'name', 'image', 'title', 'logo', 'account_type'];

    public static function isAdmin(mixed $account): bool
    {
        return $account instanceof User && in_array($account->role, self::ADMIN_ROLES, true);
    }

    /**
     * The morph type of the logged-in account: 'user', 'organization' or null.
     */
    public static function type(mixed $account): ?string
    {
        return match (true) {
            $account instanceof User => 'user',
            $account instanceof Organization => 'organization',
            default => null,
        };
    }

    public static function owns(mixed $account, string $type, int|string $id): bool
    {
        return self::type($account) === $type && (int) $account->id === (int) $id;
    }

    public static function canManage(mixed $account, string $type, int|string $id): bool
    {
        return self::owns($account, $type, $id) || self::isAdmin($account);
    }
}
