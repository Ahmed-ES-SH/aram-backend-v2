<?php

namespace App\Models;

use App\Models\Concerns\FlushesCardCache;
use Illuminate\Database\Eloquent\Model;

class CardBenefit extends Model
{
    use FlushesCardCache;

    protected $fillable = [
        'title',
        'card_id',
    ];

    public function card()
    {
        return $this->belongsTo(Card::class);
    }
}
