<?php

namespace Modules\Nursery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Classroom extends Model
{
    use SoftDeletes;

    protected $table = 'classrooms';

    protected $guarded = ['id'];

    public function nursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class, 'nursery_id');
    }

    /**
     * Resolve localized title from classroom_translations.
     */
    public function getNameAttribute(): string
    {
        $locale = app()->getLocale();
        $translations = DB::table('classroom_translations')
            ->where('classroom_id', $this->id)
            ->pluck('title', 'locale');

        return (string) ($translations[$locale]
            ?? $translations['ar']
            ?? $translations['en']
            ?? $translations->first()
            ?? ('#' . $this->id));
    }
}
