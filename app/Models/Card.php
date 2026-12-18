<?php

namespace App\Models;

use App\Support\Helpers\TextNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Card extends Model
{
    protected $fillable = [
        'title',
        'description',
        'price_before_discount',
        'price',
        'number_of_promotional_purchases',
        'duration',
        'image',
        'order',
        'active',
        'category_id',
    ];

    public function category()
    {
        return $this->belongsTo(CardCategory::class);
    }

    public function keywords()
    {
        return $this->belongsToMany(Keyword::class, 'card_keywords', 'card_id', 'keyword_id')
            ->withTimestamps();
    }

    public function benefits()
    {
        return $this->hasMany(CardBenefit::class);
    }

    /**
     * Match the term against the title or description. Both sides go through
     * TextNormalizer first, so Arabic diacritics and letter variants (alef forms,
     * alef maqsura, taa marbuta) don't stop a match.
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $normalized = '%'.TextNormalizer::normalizeArabic($term).'%';
        $title = TextNormalizer::sqlNormalizeColumn('title');
        $description = TextNormalizer::sqlNormalizeColumn('description');

        return $query->where(function (Builder $q) use ($normalized, $title, $description) {
            $q->whereRaw("$title LIKE ?", [$normalized])
                ->orWhereRaw("$description LIKE ?", [$normalized]);
        });
    }
}
