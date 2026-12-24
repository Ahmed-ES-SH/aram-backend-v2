<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ArticleComment extends Model
{
    use HasFactory;

    public const MAX_LENGTH = 500;

    protected $fillable = [
        'content',
        'user_id',
        'article_id',
        'parent_id',
        'likes_count',
        'status',
    ];

    // The comment this one replies to.
    public function parent()
    {
        return $this->belongsTo(ArticleComment::class, 'parent_id');
    }

    // Replies to this comment.
    public function replies()
    {
        return $this->hasMany(ArticleComment::class, 'parent_id');
    }

    public function article()
    {
        return $this->belongsTo(Article::class, 'article_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function likes()
    {
        return $this->belongsToMany(User::class, 'comment_likes', 'comment_id', 'user_id')->withTimestamps();
    }
}
