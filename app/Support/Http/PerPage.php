<?php

namespace App\Support\Http;

use Illuminate\Http\Request;

/**
 * Reads `per_page` from the query string, kept between 1 and a maximum so one request
 * cannot ask for every row at once.
 */
class PerPage
{
    public const MAX = 100;

    public static function from(Request $request, int $default = 15): int
    {
        return max(1, min(self::MAX, (int) $request->input('per_page', $default)));
    }
}
