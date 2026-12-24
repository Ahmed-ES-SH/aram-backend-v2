<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Offer extends Model
{
    protected $fillable = [
        'title',
        'description',
        'image',
        'number_of_uses',
        'usage_limit',
        'discount_type',
        'discount_value',
        'code',
        'start_date',
        'end_date',
        'status',
        'organization_id',
        'category_id',
    ];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function categories()
    {
        return $this->belongsToMany(Category::class, 'category_offer');
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Offers the public may see: active, not past their end date, from a published organization.
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('status', 'active')
            ->whereDate('end_date', '>=', now())
            ->whereHas('organization', fn (Builder $q) => $q->where('status', 'published'));
    }

    public function scopeFilterByCategories($query, $categories)
    {
        if (empty($categories)) {
            return $query;
        }

        // Convert single ID to array if necessary
        $categories = is_array($categories) ? $categories : [$categories];

        return $query->whereHas('categories', function ($q) use ($categories) {
            $q->whereIn('categories.id', $categories);
        });
    }
}
