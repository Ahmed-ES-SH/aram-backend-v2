<?php

namespace App\Models;

use App\Models\Concerns\FlushesServicePageCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServicePageTestimonial extends Model
{
    use FlushesServicePageCache;

    protected $fillable = [
        'service_page_id',
        'name_ar',
        'name_en',
        'text_ar',
        'text_en',
        'rating',
        'avatar',
        'order',
    ];

    protected $casts = [
        'rating' => 'integer',
    ];

    public function servicePage(): BelongsTo
    {
        return $this->belongsTo(ServicePage::class);
    }
}
