<?php

namespace App\Models;

use App\Models\Concerns\FlushesServicePageCache;
use App\Models\Concerns\HasActiveFlag;
use App\Models\Concerns\SearchesTitle;
use Illuminate\Database\Eloquent\Model;

class ServiceCategory extends Model
{
    use FlushesServicePageCache, HasActiveFlag, SearchesTitle;

    protected $fillable = [
        'title_en',
        'title_ar',
        'bg_color',
        'icon_name',
        'is_active',
        'image',
    ];

    public function services()
    {
        return $this->hasMany(ServicePage::class);
    }
}
