<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Support\Carbon;

/**
 * Laravel's `date` rule accepts any text PHP can read as a date, but MySQL refuses most of it.
 * These rewrite a readable date in the form its column takes, before the rules run. Anything
 * else is left as it was sent for the rules to judge.
 */
trait ConvertsDates
{
    /**
     * For `date` columns, with the rule `date_format:Y-m-d`. A time with a zone is left, and so
     * refused: `2000-01-01T22:00:00Z` is how a browser in Oman writes 2 January, and saving
     * either day would be a guess.
     */
    protected function convertToDate(string ...$fields): void
    {
        foreach ($fields as $field) {
            $date = $this->readableDate($field);
            $hasZone = (date_parse((string) $this->input($field))['is_localtime'] ?? false);

            if ($date !== null && (! $hasZone || $date->isStartOfDay())) {
                $this->replaceField($field, $date->format('Y-m-d'));
            }
        }
    }

    /**
     * For `datetime` columns, which hold UTC. A time without a zone is taken as UTC.
     */
    protected function convertToUtc(string ...$fields): void
    {
        foreach ($fields as $field) {
            $date = $this->readableDate($field);

            if ($date !== null) {
                $this->replaceField($field, $date->utc()->format('Y-m-d H:i:s'));
            }
        }
    }

    private function readableDate(string $field): ?Carbon
    {
        $value = $this->input($field);

        return is_string($value) && strtotime($value) !== false ? Carbon::parse($value) : null;
    }

    private function replaceField(string $field, string $value): void
    {
        $input = $this->input();
        data_set($input, $field, $value);
        $this->merge(array_intersect_key($input, [strtok($field, '.') => true]));
    }
}
