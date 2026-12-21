<?php

namespace Modules\Nursery\Models;

use Illuminate\Database\Eloquent\Model;

class PackageTranslation extends Model
{
    protected $table = 'package_translations';

    public $timestamps = false;

    protected $fillable = [
        'package_id',
        'locale',
        'title',
        'body',
    ];
}
