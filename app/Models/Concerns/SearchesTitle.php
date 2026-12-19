<?php

namespace App\Models\Concerns;

use App\Support\Helpers\TextNormalizer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Title search for models with `title_ar` and `title_en`, where Arabic letter variants
 * (such as ة and ه) match each other.
 */
trait SearchesTitle
{
    public function scopeWhereTitleLike(Builder $query, string $term): Builder
    {
        $normalizedTerm = TextNormalizer::normalizeArabic($term);
        $normalizedTitle = TextNormalizer::sqlNormalizeColumn('title_ar');

        return $query->where(function (Builder $q) use ($normalizedTerm, $normalizedTitle) {
            $q->whereRaw("$normalizedTitle LIKE ?", ["%$normalizedTerm%"])
                ->orWhere('title_en', 'LIKE', "%$normalizedTerm%");
        });
    }
}
