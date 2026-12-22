<?php

namespace App\Models;

use App\Models\Concerns\FlushesContentCache;
use Illuminate\Database\Eloquent\Model;

class QuestionAnswer extends Model
{
    use FlushesContentCache;

    protected $fillable = [
        'question',
        'answer',
        'user_id',
        'is_visible',
    ];

    protected $table = 'question_answers';
}
