<?php

namespace App\Models;

use App\Models\Concerns\FlushesContentCache;
use App\Models\Concerns\FlushesServicePageCache;
use Illuminate\Database\Eloquent\Model;

class WebsiteVideo extends Model
{
    use FlushesContentCache, FlushesServicePageCache;

    protected $fillable = [
        'video_id',
        'video_url',
        'video_image',
        'video_type',
        'aspect_ratio',
        'is_file',
    ];
}
