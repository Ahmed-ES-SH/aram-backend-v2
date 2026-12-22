<?php

namespace App\Models;

use App\Models\Concerns\FlushesContentCache;
use App\Models\Concerns\HasActiveFlag;
use App\Models\Concerns\SearchesTitle;
use Illuminate\Database\Eloquent\Model;

class SubCategory extends Model
{
    use FlushesContentCache, HasActiveFlag, SearchesTitle;

    protected $fillable = [
        'title_en',
        'title_ar',
        'bg_color',
        'icon_name',
        'image',
        'is_active',
        'parent_id',
    ];

    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id', 'id');
    }

    public function organizations()
    {
        return $this->belongsToMany(
            Organization::class,
            'organization_sub_categories',   // pivot table
            'subcategory_id',            // FK in pivot
            'organization_id'            // FK in pivot
        );
    }
}
