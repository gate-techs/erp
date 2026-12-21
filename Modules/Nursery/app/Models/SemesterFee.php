<?php

namespace Modules\Nursery\Models;

use App\Models\User;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SemesterFee extends Model implements TranslatableContract
{
    use SoftDeletes, Translatable;

    protected $table = 'semester_fees';

    public string $translationModel = SemesterFeeTranslation::class;

    public string $translationForeignKey = 'semester_fee_id';

    public array $translatedAttributes = [
        'title',
        'body',
    ];

    protected $fillable = [
        'user_id',
        'nursery_id',
        'branch_id',
        'classroom_id',
        'semester_id',
        'stage_id',
        'fee',
        'sort',
        'status',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'fee'    => 'float',
        'sort'   => 'integer',
        'status' => 'boolean',
    ];

    public function nursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class, 'nursery_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(NurseryBranch::class, 'branch_id');
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class, 'semester_id');
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class, 'stage_id');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
