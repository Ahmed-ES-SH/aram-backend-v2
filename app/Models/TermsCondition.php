<?php

namespace App\Models;

use App\Models\Concerns\FlushesContentCache;
use Illuminate\Database\Eloquent\Model;

class TermsCondition extends Model
{
    use FlushesContentCache;

    protected $fillable = ['content_en', 'content_ar'];
}
