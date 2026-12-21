<?php

namespace Modules\Nursery\Models;

use Illuminate\Database\Eloquent\Model;

class SemesterFeeTranslation extends Model
{
    protected $table = 'semester_fee_translations';

    public $timestamps = false;

    protected $fillable = [
        'semester_fee_id',
        'locale',
        'title',
        'body',
    ];
}
