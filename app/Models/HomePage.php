<?php

namespace App\Models;

use App\Models\Concerns\FlushesContentCache;
use App\Models\Concerns\HasContentColumns;
use Illuminate\Database\Eloquent\Model;

class HomePage extends Model
{
    use FlushesContentCache, HasContentColumns;

    protected $fillable = ['image', 'video'];
}
