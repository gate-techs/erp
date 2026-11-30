<?php

namespace Modules\HR\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeductionApproval extends Model
{
    protected $table = 'hr_deduction_approvals';

    protected $fillable = [
        'employee_id',
        'month',
        'start_date',
        'end_date',
        'hr_opinion',
        'hr_approved',
        'hr_approved_by',
        'hr_approved_at',
        'ceo_opinion',
        'ceo_approved',
        'ceo_approved_by',
        'ceo_approved_at',
    ];

    protected $casts = [
        'start_date'      => 'date:Y-m-d',
        'end_date'        => 'date:Y-m-d',
        'hr_approved'     => 'boolean',
        'hr_approved_at'  => 'datetime',
        'ceo_approved'    => 'boolean',
        'ceo_approved_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function hrApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hr_approved_by');
    }

    public function ceoApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ceo_approved_by');
    }
}
