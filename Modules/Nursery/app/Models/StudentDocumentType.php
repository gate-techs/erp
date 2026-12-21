<?php

namespace Modules\Nursery\Models;

use Illuminate\Database\Eloquent\Model;

class StudentDocumentType extends Model
{
    protected $table = 'student_document_types';

    protected $fillable = ['name_ar', 'name_en', 'is_required', 'has_expiry', 'sort', 'status'];

    protected $casts = [
        'is_required' => 'boolean',
        'has_expiry'  => 'boolean',
        'status'      => 'boolean',
    ];

    public function getNameAttribute(): string
    {
        return app()->getLocale() === 'ar' ? $this->name_ar : ($this->name_en ?: $this->name_ar);
    }
}
