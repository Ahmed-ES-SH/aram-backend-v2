<?php

namespace App\Models;

use App\Models\Concerns\FlushesBlogCache;
use Illuminate\Database\Eloquent\Model;

class ArticleTag extends Model
{
    use FlushesBlogCache;

    protected $fillable = ['tag_id', 'article_id'];

    public function article()
    {
        return $this->belongsTo(Article::class);
    }
}
