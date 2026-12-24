<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A location in a JSON column. Forms send it as a JSON string, which the `array` cast would
 * encode a second time, so it is decoded on the way in, and on the way out for rows saved that
 * way. Plain text, such as a street address, stays text.
 *
 * @implements CastsAttributes<array<string, mixed>|string|null, array<string, mixed>|string|null>
 */
class JsonLocation implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): array|string|null
    {
        return $value === null ? null : $this->decoded(json_decode($value, true));
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : json_encode($this->decoded($value), JSON_UNESCAPED_UNICODE);
    }

    private function decoded(mixed $location): array|string|null
    {
        $inner = is_string($location) ? json_decode($location, true) : null;

        return is_array($inner) ? $inner : $location;
    }
}
