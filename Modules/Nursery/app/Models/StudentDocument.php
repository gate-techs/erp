<?php

namespace Modules\Nursery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentDocument extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    protected $table = 'student_documents';

    protected $fillable = [
        'student_id', 'document_type_id', 'file_path', 'original_name', 'status',
        'expiry_date', 'rejection_reason', 'reviewed_by', 'reviewed_at', 'created_by',
    ];

    protected $casts = [
        'expiry_date' => 'date',
        'reviewed_at' => 'datetime',
    ];

    public function type(): BelongsTo
    {
        return $this->belongsTo(StudentDocumentType::class, 'document_type_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function getFileUrlAttribute(): string
    {
        return asset('storage/' . $this->file_path);
    }
}
