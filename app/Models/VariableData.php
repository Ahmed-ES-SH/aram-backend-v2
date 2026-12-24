<?php

namespace App\Models;

use App\Models\Concerns\FlushesContentCache;
use App\Models\Concerns\HasContentColumns;
use Illuminate\Database\Eloquent\Model;

class VariableData extends Model
{
    use FlushesContentCache, HasContentColumns;
}
