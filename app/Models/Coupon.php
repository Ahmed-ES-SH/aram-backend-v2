<?php

namespace App\Models;

use App\Models\Concerns\HasDateRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    use HasDateRange;

    /** The most the discount_value column, decimal(10,2), can hold. */
    public const MAX_DISCOUNT_VALUE = 99999999.99;

    protected $fillable = [
        'title',
        'description',
        'image',
        'code',
        'type',
        'benefit_type',
        'discount_value',
        'start_date',
        'end_date',
        'category_id',
        'usage_limit',
        'status',
    ];

    public static function maxDiscount(mixed $benefitType): float
    {
        return $benefitType === 'percentage' ? 100 : self::MAX_DISCOUNT_VALUE;
    }

    /**
     * Coupons whose end has not passed. An end saved as a date alone is midnight; it lasts to the
     * end of that day in Oman.
     */
    public function scopeNotEnded(Builder $query): Builder
    {
        $todayInOman = now(config('app.booking_timezone'))->toDateString();

        return $query->where(fn (Builder $q) => $q
            ->whereNull('end_date')
            ->orWhere('end_date', '>=', now())
            ->orWhere(fn (Builder $wholeDay) => $wholeDay
                ->whereTime('end_date', '00:00:00')
                ->whereDate('end_date', '>=', $todayInOman)));
    }

    // Many-to-Many with Users
    public function users()
    {
        return $this->belongsToMany(User::class, 'coupon_users', 'coupon_id', 'user_id')
            ->withTimestamps();
    }

    // Many-to-Many with Centers
    public function organizations()
    {
        return $this->belongsToMany(Organization::class, 'coupon_organizations', 'coupon_id', 'organization_id')
            ->withTimestamps();
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function usages()
    {
        return $this->hasMany(CouponUsage::class);
    }

    public function subCategories()
    {
        return $this->belongsToMany(
            SubCategory::class,
            'coupon_categories',   // pivot table
            'coupon_id',           // FK in pivot
            'subcategory_id'             // FK in pivot
        );
    }
}
