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
        return TextNormalizer::whereContains($query, ['title_ar', 'title_en'], $term);
    }
}
