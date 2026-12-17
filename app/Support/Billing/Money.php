<?php

namespace App\Support\Billing;

/**
 * Converts prices stored as decimal strings to the smallest currency unit
 * that payment gateways expect, using integer math only.
 */
final class Money
{
    private const THREE_DECIMAL = ['bhd', 'jod', 'kwd', 'omr', 'tnd'];

    private const ZERO_DECIMAL = ['bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf'];

    private static function decimals(string $currency): int
    {
        $currency = strtolower($currency);

        if (in_array($currency, self::THREE_DECIMAL, true)) {
            return 3;
        }

        return in_array($currency, self::ZERO_DECIMAL, true) ? 0 : 2;
    }

    /**
     * @param  string|int  $amount  a non-negative decimal such as "12.50", as the database returns it
     */
    public static function toMinor(string|int $amount, string $currency): int
    {
        $decimals = self::decimals($currency);
        [$whole, $fraction] = array_pad(explode('.', trim((string) $amount)), 2, '');
        $digits = str_pad(substr($fraction, 0, $decimals + 1), $decimals + 1, '0');

        // Keep one extra digit so the amount rounds half up instead of truncating.
        $minor = intdiv((int) $whole * (10 ** ($decimals + 1)) + (int) $digits + 5, 10);

        // Stripe rejects three-decimal amounts whose last digit isn't 0.
        return $decimals === 3 ? intdiv($minor + 5, 10) * 10 : $minor;
    }

    /**
     * Round a computed amount (such as a discount) down to a value Stripe accepts.
     */
    public static function roundDown(int $minor, string $currency): int
    {
        return self::decimals($currency) === 3 ? intdiv($minor, 10) * 10 : $minor;
    }

    public static function toMajor(int $minor, string $currency): string
    {
        $decimals = self::decimals($currency);

        return number_format($minor / (10 ** $decimals), $decimals, '.', '');
    }
}
