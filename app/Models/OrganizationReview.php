<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrganizationReview extends Model
{
    use HasFactory;

    protected $fillable = [
        'stars',
        'head_line',
        'content',
        'like_counts',
        'user_id',
        'organization_id',
    ];

    /**
     * The organization's rating and review count follow its reviews.
     */
    protected static function booted(): void
    {
        static::created(fn (self $review) => Organization::refreshReviewTotals($review->organization_id));
        static::deleted(fn (self $review) => Organization::refreshReviewTotals($review->organization_id));
        static::updated(function (self $review) {
            if ($review->wasChanged('stars')) {
                Organization::refreshReviewTotals($review->organization_id);
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
