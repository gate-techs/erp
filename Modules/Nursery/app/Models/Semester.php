<?php

namespace Modules\Nursery\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Semester extends Model implements TranslatableContract
{
    use SoftDeletes, Translatable;

    protected $table = 'semesters';

    public string $translationModel = SemesterTranslation::class;

    public string $translationForeignKey = 'semester_id';

    public array $translatedAttributes = [
        'title',
        'body',
    ];

    protected $fillable = [
        'user_id',
        'nursery_id',
        'start_date',
        'end_date',
        'semester_fees',
        'bus_fees',
        'sort',
        'status',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'status' => 'boolean',
        'sort'   => 'integer',
    ];

    public function nursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class, 'nursery_id');
    }
}
