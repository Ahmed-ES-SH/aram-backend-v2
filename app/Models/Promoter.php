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
     * Promoters whose user or organization still exists.
     */
    public function scopeWithExistingAccount(Builder $query): Builder
    {
        return $query->whereHasMorph('promoter', [User::class, Organization::class]);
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

        return $query->where(function (Builder $q) use ($term) {
            $q->where(fn (Builder $code) => TextNormalizer::whereContains($code, ['referral_code'], $term))
                ->orWhereHasMorph('promoter', [User::class, Organization::class], fn (Builder $account, string $type) => TextNormalizer::whereContains(
                    $account,
                    $type === User::class ? ['name', 'email', 'phone'] : ['title', 'email', 'phone_number'],
                    $term,
                ));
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
