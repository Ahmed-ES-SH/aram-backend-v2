<?php

namespace App\Models;

use App\Models\Concerns\HasDateRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Offer extends Model
{
    use HasDateRange;

    /** The most the discount_value column, decimal(10,2), can hold. */
    public const MAX_DISCOUNT_VALUE = 99999999.99;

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

    /** Today's date in Oman, the calendar that offer dates are in. */
    public static function today(): string
    {
        return now(config('app.booking_timezone'))->toDateString();
    }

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
     * Offers the public may see: active, started, not past their end date, from a published
     * organization.
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('status', 'active')
            ->whereDate('start_date', '<=', self::today())
            ->whereDate('end_date', '>=', self::today())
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
