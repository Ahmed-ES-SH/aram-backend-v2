<?php

namespace App\Models;

use App\Support\Helpers\TextNormalizer;
use Illuminate\Database\Eloquent\Model;

class Promoter extends Model
{
    protected $fillable = [
        'promoter_type',
        'promoter_id',
        'referral_code',
        'total_visits',
        'total_signups',
        'total_purchases',
        'total_purchases_services',
        'total_earnings',
        'discount_percentage',
        'status',
    ];

    /**
     * Get the parent promotable model (user or center).
     */
    public function promoter()
    {
        return $this->belongsTo(User::class, 'promoter_id');
    }

    /**
     * Match the account's name, email or phone, or the promoter's referral code.
     * Arabic letter variants match each other.
     */
    public function scopeSearchInPromoterData($query, $term)
    {
        if (! $term) {
            return $query;
        }

        $like = '%'.TextNormalizer::normalizeArabic($term).'%';
        $matches = fn (string $column) => TextNormalizer::sqlNormalizeColumn($column).' LIKE ?';

        return $query->where(function ($q) use ($like, $matches) {
            $q->whereRaw($matches('referral_code'), [$like])
                ->orWhereHas('promoter', function ($account) use ($like, $matches) {
                    $account->whereRaw($matches('name'), [$like])
                        ->orWhereRaw($matches('email'), [$like])
                        ->orWhereRaw($matches('phone'), [$like]);
                });
        });
    }

    /**
     * Generate a new unique referral code.
     */
    public static function generateReferralCode(): string
    {
        do {
            $code = strtoupper(bin2hex(random_bytes(4))); // 8-character random code
        } while (self::where('referral_code', $code)->exists());

        return $code;
    }

    public function referrals()
    {
        return $this->hasMany(Referral::class);
    }

    public function activities()
    {
        return $this->hasMany(PromotionActivity::class, 'promoter_id', 'promoter_id');
    }
}
