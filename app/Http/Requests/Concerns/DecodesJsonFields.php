<?php

namespace App\Http\Requests\Concerns;

/**
 * Multipart forms cannot send nested data, so they send a list or an object as a JSON string.
 */
trait DecodesJsonFields
{
    /**
     * Decodes the named fields that were sent as JSON strings. Anything else, a field that was
     * not sent included, is left for the rules to judge.
     */
    protected function decodeJsonFields(string ...$fields): void
    {
        foreach ($fields as $field) {
            $value = $this->input($field);

            if (is_string($value) && json_validate($value)) {
                $this->merge([$field => json_decode($value, true)]);
            }
        }
    }
}
