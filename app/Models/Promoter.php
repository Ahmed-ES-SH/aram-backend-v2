<?php

namespace App\Models;

use App\Support\Auth\AccountAccess;
use App\Support\Helpers\TextNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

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
     * The user or organization that promotes. `promoter_type` holds the morph alias, so a
     * user and an organization with the same id each get their own promoter.
     */
    public function promoter(): MorphTo
    {
        return $this->morphTo('promoter', 'promoter_type', 'promoter_id');
    }

    /**
     * Whether this promoter is the given account. A promoter may not use their own code.
     */
    public function isAccount(User|Organization $account): bool
    {
        return $this->promoter_type === AccountAccess::type($account) && (int) $this->promoter_id === (int) $account->id;
    }

    /**
     * Loads the promoting account with the same public fields for both account types:
     * id, name, email, image and phone.
     */
    public function scopeWithAccount(Builder $query): Builder
    {
        return $query->with(['promoter' => fn (MorphTo $account) => $account->constrain([
            User::class => fn ($users) => $users->select('id', 'name', 'email', 'image', 'phone', 'role'),
            Organization::class => fn ($organizations) => $organizations
                ->select('id', 'title as name', 'email', 'logo as image', 'phone_number as phone'),
        ])]);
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
                ->orWhereHasMorph('promoter', [User::class, Organization::class], function ($account, string $type) use ($like, $matches) {
                    [$name, $phone] = $type === User::class ? ['name', 'phone'] : ['title', 'phone_number'];

                    $account->whereRaw($matches($name), [$like])
                        ->orWhereRaw($matches('email'), [$like])
                        ->orWhereRaw($matches($phone), [$like]);
                });
        });
    }

    public function referrals()
    {
        return $this->hasMany(Referral::class);
    }

    public function activities()
    {
        return $this->hasMany(PromotionActivity::class, 'promoter_id', 'promoter_id')
            ->where('promotion_activities.promoter_type', $this->promoter_type);
    }
}
