<?php

namespace App\Support\Helpers;

use Illuminate\Database\Eloquent\Builder;

/**
 * Text search that ignores how Arabic is spelled: letter variants (ة and ه, ئ and ي) match each
 * other, and marks such as tashkeel don't count. The search term and the column go through the
 * same steps, one in PHP and one in SQL, so both read the lists below.
 */
class TextNormalizer
{
    /** Letter => the letter it is searched as. */
    public const LETTERS = ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ئ' => 'ي', 'ؤ' => 'و', 'ة' => 'ه'];

    /** Tashkeel, hamza and madda marks, the small alef and the tatweel. */
    public const MARKS = [
        "\u{064B}", "\u{064C}", "\u{064D}", "\u{064E}", "\u{064F}", "\u{0650}", "\u{0651}",
        "\u{0652}", "\u{0653}", "\u{0654}", "\u{0655}", "\u{0670}", "\u{0640}",
    ];

    public static function normalizeArabic(string $text): string
    {
        $text = strtr(str_replace(self::MARKS, '', trim($text)), self::LETTERS);

        return preg_replace('/\s+/', ' ', $text);
    }

    /**
     * The same steps as an SQL expression for a column. Pass a fixed column name, never input.
     * REGEXP_REPLACE would be shorter, but MySQL stops it with a timeout error on a long article.
     */
    public static function sqlNormalizeColumn(string $column): string
    {
        $sql = $column;

        foreach ([...array_fill_keys(self::MARKS, ''), ...self::LETTERS] as $character => $searchedAs) {
            $sql = "REPLACE({$sql}, '{$character}', '{$searchedAs}')";
        }

        return "LOWER({$sql})";
    }

    /**
     * Keeps the rows where any of the columns contains the term. A % or _ in the term is looked
     * for as it is, not as a wildcard.
     *
     * @param  list<string>  $columns  fixed column names, never input
     */
    public static function whereContains(Builder $query, array $columns, string $term): Builder
    {
        $like = '%'.addcslashes(self::normalizeArabic($term), '\\%_').'%';

        return $query->where(function (Builder $q) use ($columns, $like) {
            foreach ($columns as $column) {
                $q->orWhereRaw(self::sqlNormalizeColumn($column).' LIKE ?', [$like]);
            }
        });
    }
}
