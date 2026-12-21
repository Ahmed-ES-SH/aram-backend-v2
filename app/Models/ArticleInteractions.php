<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArticleInteractions extends Model
{
    protected $fillable = [
        'loves',
        'likes',
        'dislikes',
        'laughters',
        'article_id',
        'total_reactions',
    ];

    public function article()
    {
        return $this->belongsTo(Article::class, 'article_id');
    }

    /**
     * Also sends the total under its old camelCase name until the frontend reads total_reactions.
     */
    public function toArray(): array
    {
        $attributes = parent::toArray();

        if (array_key_exists('total_reactions', $attributes)) {
            $attributes['totalReactions'] = $attributes['total_reactions'];
        }

        return $attributes;
    }
}
