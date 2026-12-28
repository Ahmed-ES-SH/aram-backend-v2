<?php

namespace App\Http\Resources\Billing;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An invoice in the admin list, with who pays it.
 *
 * @mixin \App\Models\Invoice
 */
class InvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'invoice_type' => $this->invoice_type,
            'status' => $this->status,
            'total_invoice' => $this->total_invoice,
            'currency' => $this->currency,
            'payment_date' => $this->payment_date,
            'created_at' => $this->created_at,
            // Null once the account has been deleted.
            'owner' => $this->owner === null ? null : [
                'id' => $this->owner->id,
                'account_type' => $this->owner_type,
                'name' => $this->owner->name ?? $this->owner->title,
                'email' => $this->owner->email,
            ],
        ];
    }
}
