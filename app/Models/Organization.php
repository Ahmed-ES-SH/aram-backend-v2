<?php

namespace App\Models;

use App\Casts\JsonLocation;
use App\Models\Concerns\HasDeviceSessions;
use App\Models\Concerns\ReverifiesChangedEmail;
use App\Support\Helpers\TextNormalizer;
use App\Support\Locations\OmanCities;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

class Organization extends Model
{
    use HasApiTokens, HasDeviceSessions, HasFactory, Notifiable, ReverifiesChangedEmail;

    /**
     * Sign-in activity and internal columns that only the organization itself and admins see.
     * Hide them wherever a guest or another account can read an organization.
     */
    public const PRIVATE_PROFILE_FIELDS = [
        'failed_attempts', 'last_login_at', 'last_seen_at', 'is_signed',
        'email_verified', 'email_verified_at', 'email_verification_expires_at',
        'user_id', 'coupon_id', 'usage_limit', 'current_usage', 'account_type',
    ];

    protected $fillable = [
        'email',
        'password',
        'title',
        'description',
        'location',
        'features',
        'accaptable_message',
        'unaccaptable_message',
        'confirmation_price',
        'confirmation_status',
        'phone_number',
        'open_at',
        'close_at',
        'url',
        'email_verified',
        'email_verified_at',
        'email_verification_token',
        'status',
        'order',
        'image',
        'logo',
        'booking_status',
        'is_signed',
        'number_of_reservations',
        'account_type',
        'cooperation_file',
        'active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'email_verification_token',
    ];

    protected function casts(): array
    {
        return [
            'location' => JsonLocation::class,
            'last_login_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'email_verification_expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // The dashboard counts organizations per city, so the city follows the location.
        static::saving(function (Organization $organization) {
            if ($organization->isDirty('location')) {
                $organization->city = OmanCities::nearestTo($organization->location);
            }
        });
    }

    public function subCategories()
    {
        return $this->belongsToMany(
            SubCategory::class,
            'organization_sub_categories',   // pivot table
            'organization_id',           // FK in pivot
            'subcategory_id'             // FK in pivot
        );
    }

    public function categories()
    {
        return $this->belongsToMany(
            Category::class,
            'organization_categories',   // pivot table
            'organization_id',           // FK in pivot
            'category_id'             // FK in pivot
        );
    }

    /**
     * Recounts `rating` (the average stars, two decimals) and `reviews_count` from the
     * organization's reviews in one statement, so two reviews saved at once both count.
     */
    public static function refreshReviewTotals(int $organizationId): void
    {
        $reviews = fn (string $aggregate) => DB::raw(
            "(SELECT {$aggregate} FROM organization_reviews WHERE organization_reviews.organization_id = organizations.id)"
        );

        static::query()->toBase()->where('id', $organizationId)->update([
            'rating' => $reviews('COALESCE(ROUND(AVG(stars), 2), 0)'),
            'reviews_count' => $reviews('COUNT(*)'),
        ]);
    }

    public function promoter(): MorphOne
    {
        return $this->morphOne(Promoter::class, 'promoter', 'promoter_type', 'promoter_id');
    }

    public function offers()
    {
        return $this->hasMany(Offer::class);
    }

    public function keywords()
    {
        return $this->belongsToMany(Keyword::class, 'organization_keywords', 'organization_id', 'keyword_id')
            ->withTimestamps();
    }

    public function benefits()
    {
        return $this->hasMany(OrganizationBenefit::class);
    }

    public function messages()
    {
        return $this->morphMany(Message::class, 'sender');
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class, 'recipient_id')->where('recipient_type', 'organization');
    }

    public function receivedMessages()
    {
        return $this->hasMany(Message::class, 'receiver_id')
            ->where('receiver_type', 'organization');
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    // Many-to-Many with Coupons
    public function coupons()
    {
        return $this->belongsToMany(Coupon::class, 'coupon_organizations')
            ->withTimestamps();
    }

    public function scopeSearchNormalized($query, $term)
    {
        if (! $term) {
            return $query;
        }

        $normalizedQuery = TextNormalizer::normalizeArabic($term);

        $normalizedTitle = "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(title, 'ة', 'ه'), 'ى', 'ي'), 'أ', 'ا'), 'إ', 'ا'), 'آ', 'ا'), 'ؤ', 'و'))";
        $normalizedEmail = "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(email, 'ة', 'ه'), 'ى', 'ي'), 'أ', 'ا'), 'إ', 'ا'), 'آ', 'ا'), 'ؤ', 'و'))";
        $normalizedDescription = "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(description, 'ة', 'ه'), 'ى', 'ي'), 'أ', 'ا'), 'إ', 'ا'), 'آ', 'ا'), 'ؤ', 'و'))";

        return $query->where(function ($q) use ($normalizedQuery, $normalizedTitle, $normalizedEmail, $normalizedDescription) {
            $q->whereRaw("$normalizedTitle LIKE ?", ["%$normalizedQuery%"])
                ->orWhereRaw("$normalizedEmail LIKE ?", ["%$normalizedQuery%"])
                ->orWhereRaw("$normalizedDescription LIKE ?", ["%$normalizedQuery%"]);
        });
    }

    public static function generateUniqueOrder()
    {
        $retry = 0;
        $maxRetries = 3;

        while ($retry < $maxRetries) {
            try {
                // Lock table and get latest order safely
                $maxOrder = self::lockForUpdate()->max('order') ?? 0;

                return $maxOrder + 1;
            } catch (\Illuminate\Database\QueryException $e) {
                if (str_contains($e->getMessage(), 'Duplicate entry')) {
                    $retry++;
                    usleep(100000); // wait 100ms and retry

                    continue;
                }
                throw $e;
            }
        }

        throw new \Exception('Failed to assign unique order after multiple attempts.');
    }
}
