<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'account_type',
        'type',
        'direction',
        'amount',
        'status',
        'source_type',
        'source_id',
        'note',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    /**
     * The user or organization this belongs to. `account_type` holds the morph alias
     * ('user' or 'organization'), so the id is read as the right kind of account.
     */
    public function account(): MorphTo
    {
        return $this->morphTo('account', 'account_type', 'user_id');
    }

    /**
     * Records the purchase that a paid cards invoice stands for, dated when it was paid. The
     * source names the invoice, so a second call can be told from a second purchase.
     */
    public static function recordCardPurchase(Invoice $invoice): self
    {
        return self::forceCreate([
            'user_id' => $invoice->owner_id,
            'account_type' => $invoice->owner_type,
            'type' => 'purchase',
            'direction' => 'out',
            'amount' => $invoice->total_invoice,
            'status' => 'completed',
            'source_type' => 'invoices',
            'source_id' => $invoice->id,
            'created_at' => $invoice->payment_date,
        ]);
    }
}
