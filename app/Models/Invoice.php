<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Invoice extends Model
{
    /** Paid, but what was bought could not be delivered (a booked time was taken, or the order was already paid); an admin refunds it. */
    public const STATUS_REFUND_DUE = 'refund_due';

    /** The amount or currency that arrived is not the one asked for; nothing was delivered. An admin decides. */
    public const STATUS_NEEDS_REVIEW = 'needs_review';

    public const STATUSES = ['pending', 'canceled', 'paid', self::STATUS_REFUND_DUE, self::STATUS_NEEDS_REVIEW];

    public const TYPES = ['cards', 'book', 'service', 'deal_service'];

    /** Statuses after which a payment needs no more handling. */
    public const SETTLED_STATUSES = ['paid', self::STATUS_REFUND_DUE, self::STATUS_NEEDS_REVIEW];

    protected $fillable = [
        'invoice_number',
        'total_invoice',
        'invoice_type',
        'tax_amount',
        'owner_id',
        'owner_type',
        'status',
        'currency',
        'payment_method',
        'before_discount',
        'discount',
        'ref_code',
        'amount_minor',
        'gateway_session_id',
        'payment_date',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'payment_date' => 'datetime',
    ];

    /** The payer as a relation, for lists. */
    public function owner(): MorphTo
    {
        return $this->morphTo('owner', 'owner_type', 'owner_id');
    }

    /**
     * The account that pays this invoice. owner_type holds 'user' or 'organization'.
     */
    public function payer(): User|Organization|null
    {
        return match ($this->owner_type) {
            'user' => User::find($this->owner_id),
            'organization' => Organization::find($this->owner_id),
            default => null,
        };
    }
}
