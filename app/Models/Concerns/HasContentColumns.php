<?php

namespace App\Models\Concerns;

/**
 * For the editable site data kept in `column_1` to `column_30`. A column holds plain text, or a
 * list or an object as a JSON string, which every answer shows decoded.
 */
trait HasContentColumns
{
    public const CONTENT_COLUMN_COUNT = 30;

    /**
     * @return list<string> `column_1` up to `column_{$limit}`, and never past the last one
     */
    public static function contentColumnNames(int $limit = self::CONTENT_COLUMN_COUNT): array
    {
        $names = [];
        for ($number = 1; $number <= min($limit, self::CONTENT_COLUMN_COUNT); $number++) {
            $names[] = 'column_'.$number;
        }

        return $names;
    }

    public function getFillable()
    {
        return array_merge(parent::getFillable(), self::contentColumnNames());
    }

    /**
     * @return array<string, mixed> column name => its value, decoded when it is JSON
     */
    public function decodedColumns(int $limit = self::CONTENT_COLUMN_COUNT): array
    {
        $columns = [];
        foreach (self::contentColumnNames($limit) as $name) {
            $value = $this->getAttribute($name);
            $columns[$name] = is_string($value) && json_validate($value) ? json_decode($value, true) : $value;
        }

        return $columns;
    }

    /**
     * The columns named in the input, ready to save: lists and objects become JSON strings.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function encodeColumns(array $input): array
    {
        return array_map(
            fn (mixed $value) => is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value,
            array_intersect_key($input, array_flip(self::contentColumnNames())),
        );
    }
}
