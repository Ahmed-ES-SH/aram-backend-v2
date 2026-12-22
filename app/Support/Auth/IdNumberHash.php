<?php

namespace App\Support\Auth;

/**
 * A fixed, keyed hash of a national ID number, so the database can check that one ID is used
 * by one account without storing the number itself. A bcrypt hash cannot do this, because it
 * is different every time.
 */
class IdNumberHash
{
    public static function of(string $idNumber): string
    {
        $normalized = preg_replace('/\s+/', '', $idNumber);

        return hash_hmac('sha256', (string) $normalized, (string) config('app.key'));
    }
}
