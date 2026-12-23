<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

class Member extends Model
{
    /** How long a newsletter confirmation link works. */
    public const CONFIRM_LINK_DAYS = 7;

    protected $fillable = ['email'];

    protected $casts = [
        'confirmed_at' => 'datetime',
    ];

    /**
     * Members who opened their confirmation link; only they get newsletters.
     */
    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->whereNotNull('confirmed_at');
    }

    public function confirmUrl(): string
    {
        return self::onApi(URL::temporarySignedRoute(
            'members.confirm', now()->addDays(self::CONFIRM_LINK_DAYS), $this, absolute: false,
        ));
    }

    /**
     * A link that never expires, so every newsletter can be unsubscribed from.
     */
    public function unsubscribeUrl(): string
    {
        return self::onApi(URL::signedRoute('members.unsubscribe', $this, absolute: false));
    }

    /**
     * Links are signed over their path only (`signed:relative`), because behind the proxy the
     * request's scheme and host can differ from APP_URL.
     */
    private static function onApi(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }
}
