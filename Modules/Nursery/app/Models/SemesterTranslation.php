<?php

namespace Modules\Nursery\Models;

use Illuminate\Database\Eloquent\Model;

class SemesterTranslation extends Model
{
    protected $table = 'semester_translations';

    public $timestamps = false;

    protected $fillable = [
        'semester_id',
        'locale',
        'title',
        'body',
    ];
}
