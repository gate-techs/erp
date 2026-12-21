<?php

namespace Modules\Nursery\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Student extends Model
{
    use SoftDeletes;

    protected $table = 'students';

    protected $guarded = ['id'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    public function nursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class, 'nursery_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(NurseryBranch::class, 'branch_id');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }

    public function withdrawalRequests(): HasMany
    {
        return $this->hasMany(StudentWithdrawalRequest::class, 'student_id');
    }

    /**
     * Resolve localized student_name from student_translations.
     */
    public function getNameAttribute(): string
    {
        $locale = app()->getLocale();
        $translations = DB::table('student_translations')
            ->where('student_id', $this->id)
            ->pluck('student_name', 'locale');

        return (string) ($translations[$locale]
            ?? $translations['ar']
            ?? $translations['en']
            ?? $translations->first()
            ?? ('#' . $this->id));
    }
}
