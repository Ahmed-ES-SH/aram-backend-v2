<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class PromoterRatio extends Model
{
    /** The most the ratio columns, decimal(10,2), can hold. */
    public const MAX_RATIO = 99999999.99;

    protected $fillable = [
        'visit_ratio',
        'signup_ratio',
        'purchase_ratio',
        'service_ratio',
    ];

    /**
     * The commission ratios, which live in one row. Without that row every commission is 0: a
     * missing setting must not stop a sign-up or the delivery of a paid order.
     */
    public static function current(): self
    {
        $ratios = self::find(1);

        if ($ratios === null) {
            Log::error('The promoter_ratios row is missing, so commissions are recorded as 0.');
        }

        return $ratios ?? new self(['visit_ratio' => 0, 'signup_ratio' => 0, 'purchase_ratio' => 0, 'service_ratio' => 0]);
    }
}
