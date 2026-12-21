<?php

namespace Modules\Nursery\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class StudentSemesterFee extends Model
{
    use SoftDeletes;

    protected $table = 'student_semester_fees';

    protected $fillable = [
        'user_id',
        'semester_fee_id',
        'student_id',
        'months_count',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'months_count' => 'integer',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function semesterFee(): BelongsTo
    {
        return $this->belongsTo(SemesterFee::class, 'semester_fee_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FeePayment::class, 'student_semester_fee_id')->orderBy('payment_date', 'desc')->orderBy('id', 'desc');
    }
}
