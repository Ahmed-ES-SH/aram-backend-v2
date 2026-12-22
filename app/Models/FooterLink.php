<?php

namespace App\Models;

use App\Models\Concerns\FlushesContentCache;
use Illuminate\Database\Eloquent\Model;

class FooterLink extends Model
{
    use FlushesContentCache;

    protected $fillable = [
        'list_id',
        'link_title_en',
        'link_title_ar',
        'link_url',
    ];

    public function link()
    {
        $this->belongsTo(FooterList::class);
    }
}
