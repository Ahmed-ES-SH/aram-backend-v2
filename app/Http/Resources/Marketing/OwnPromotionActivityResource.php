<?php

namespace App\Http\Resources\Marketing;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An activity as its promoter sees it. The full record also holds the visitor's IP address and
 * the buyer's whole cart with their notes, which are for admins only.
 *
 * @mixin \App\Models\PromotionActivity
 */
class OwnPromotionActivityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'activity_type' => $this->activity_type,
            'ref_code' => $this->ref_code,
            'country' => $this->country,
            'device_type' => $this->device_type,
            'commission_amount' => $this->commission_amount,
            'is_active' => $this->is_active,
            'activity_at' => $this->activity_at,
            'created_at' => $this->created_at,
            // What was bought and for how much; null for visits and sign-ups.
            'data_type' => $this->metadata['data_type'] ?? null,
            'total_invoice' => $this->metadata['total_invoice'] ?? null,
        ];
    }
}
