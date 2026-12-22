<?php

namespace App\Models;

use App\Models\Concerns\FlushesContentCache;
use Illuminate\Database\Eloquent\Model;

class Slide extends Model
{
    use FlushesContentCache;

    protected $fillable = [
        'image',
        'title',
        'description',
        'circle_1_color',
        'circle_2_color',
        'status',
    ];

    protected $casts = ['title' => 'array', 'description' => 'array'];
}
