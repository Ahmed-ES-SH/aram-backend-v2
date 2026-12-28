<?php

namespace App\Http\Requests\Organizations\Concerns;

use App\Http\Requests\Concerns\DecodesJsonFields;

/**
 * Reads keywords and opening hours the same way in every request that saves an organization.
 */
trait ReadsOrganizationFields
{
    use DecodesJsonFields;

    /**
     * A keyword may be sent as its id or as an object with an `id`.
     */
    protected function replaceKeywordsWithIds(): void
    {
        if (is_array($this->input('keywords'))) {
            $this->merge(['keywords' => array_map(
                fn (mixed $keyword) => is_array($keyword) && isset($keyword['id']) ? $keyword['id'] : $keyword,
                $this->input('keywords'),
            )]);
        }
    }

    /**
     * Turns `09:00:00` into `09:00`, the form opening hours are saved in.
     */
    protected function dropSecondsFrom(string ...$fields): void
    {
        foreach ($fields as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => preg_replace('/^(\d{2}:\d{2}):\d{2}$/', '$1', $this->input($field))]);
            }
        }
    }
}
