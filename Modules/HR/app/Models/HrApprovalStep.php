<?php

namespace Modules\HR\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class HrApprovalStep extends Model
{
    protected $table = 'hr_approval_steps';

    protected $fillable = [
        'approvable_type',
        'approvable_id',
        'step_order',
        'step_name',
        'approver_type',
        'approver_user_id',
        'approver_role_name',
        'status',
        'acted_by',
        'acted_at',
        'notes',
    ];

    protected $casts = [
        'step_order' => 'integer',
        'acted_at'   => 'datetime',
    ];

    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    public function approverUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_user_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by');
    }
}
