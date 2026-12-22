<?php

namespace App\Models;

use App\Models\Concerns\FlushesCardCache;
use Illuminate\Database\Eloquent\Model;

class Keyword extends Model
{
    use FlushesCardCache;

    protected $fillable = ['title']; // Adjust based on your table structure

    public function cards()
    {
        return $this->belongsToMany(Card::class, 'card_keywords', 'keyword_id', 'card_id')
            ->withTimestamps();
    }
}
