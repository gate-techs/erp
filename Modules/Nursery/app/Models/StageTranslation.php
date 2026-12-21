<?php

namespace Modules\Nursery\Models;

use Illuminate\Database\Eloquent\Model;

class StageTranslation extends Model
{
    protected $table = 'stage_translations';

    public $timestamps = false;

    protected $fillable = [
        'stage_id',
        'locale',
        'title',
        'body',
    ];
}
