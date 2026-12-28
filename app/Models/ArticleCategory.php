<?php

namespace App\Models;

use App\Models\Concerns\FlushesBlogCache;
use App\Models\Concerns\SearchesTitle;
use Illuminate\Database\Eloquent\Model;

class ArticleCategory extends Model
{
    use FlushesBlogCache, SearchesTitle;

    protected $fillable = [
        'title_en',
        'title_ar',
        'image',
        'icon_name',
        'bg_color',
    ];

    public function articles()
    {
        return $this->hasMany(Article::class, 'category_id');
    }
}
