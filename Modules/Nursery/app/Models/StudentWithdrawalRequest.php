<?php

namespace Modules\Nursery\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class StudentWithdrawalRequest extends Model
{
    use SoftDeletes;

    public const FINANCE_PENDING = 'pending';
    public const FINANCE_APPROVED = 'approved';
    public const FINANCE_REJECTED = 'rejected';

    protected $table = 'student_withdrawal_requests';

    protected $fillable = [
        'nursery_id',
        'branch_id',
        'student_id',
        'civil_id',
        'classroom_id',
        'reason_for_cancellation',
        'parent_id',
        'country_code',
        'mobile',
        'parent_signature',
        'date',
        'manager_signature',
        'parental_financial_obligations',
        'management_report',
        'finance_status',
        'withdrawal_date',
        'finance_note',
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
        'applied_at',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'date' => 'date',
        'withdrawal_date' => 'date',
        'reviewed_at' => 'datetime',
        'applied_at' => 'datetime',
    ];

    public function nursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class, 'nursery_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(NurseryBranch::class, 'branch_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Computed status: rejected by finance, completed when finance approved or manager_signature is present, otherwise pending.
     */
    public function getStatusKeyAttribute(): string
    {
        if ($this->finance_status === self::FINANCE_REJECTED) {
            return 'rejected';
        }

        return $this->finance_status === self::FINANCE_APPROVED || !empty($this->manager_signature) ? 'completed' : 'pending';
    }

    /**
     * Resolve signature URL from either storage/public/withdrawal_signatures, storage/public, or public/uploads.
     */
    public function resolveSignatureUrl(?string $filename): ?string
    {
        if (empty($filename)) {
            return null;
        }

        if (str_starts_with($filename, 'http://') || str_starts_with($filename, 'https://') || str_starts_with($filename, 'data:image/')) {
            return $filename;
        }

        if (Storage::disk('public')->exists($filename)) {
            return asset('storage/' . ltrim($filename, '/'));
        }

        if (Storage::disk('public')->exists('withdrawal_signatures/' . $filename)) {
            return asset('storage/withdrawal_signatures/' . $filename);
        }

        if (file_exists(public_path('uploads/student_withdrawal_requests/' . $filename))) {
            return asset('uploads/student_withdrawal_requests/' . $filename);
        }

        if (file_exists(public_path('uploads/' . $filename))) {
            return asset('uploads/' . $filename);
        }

        return null;
    }

    public function getParentSignatureUrlAttribute(): ?string
    {
        return $this->resolveSignatureUrl($this->parent_signature);
    }

    public function getManagerSignatureUrlAttribute(): ?string
    {
        return $this->resolveSignatureUrl($this->manager_signature);
    }
}
