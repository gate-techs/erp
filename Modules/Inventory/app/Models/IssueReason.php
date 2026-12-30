<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Accounting\Models\Account;

/** Why stock is issued. A reason with an account debits its issues to that account. */
class IssueReason extends Model
{
    protected $table = 'inventory_issue_reasons';

    protected $fillable = ['entity_id', 'name_ar', 'name_en', 'account_id', 'is_active'];

    protected $casts = [
        'entity_id' => 'integer',
        'account_id' => 'integer',
        'is_active' => 'boolean',
    ];

    //------------------------------------------
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    //------------------------------------------
    public function getNameAttribute(): string
    {
        return app()->getLocale() === 'ar' ? $this->name_ar : ($this->name_en ?: $this->name_ar);
    }
}
