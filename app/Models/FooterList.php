<?php

namespace App\Models;

use App\Models\Concerns\FlushesContentCache;
use Illuminate\Database\Eloquent\Model;

class FooterList extends Model
{
    use FlushesContentCache;

    protected $fillable = [
        'title',
    ];

    public function links()
    {
        return $this->hasMany(FooterLink::class, 'list_id');
    }
}
