<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Prepaid expense amortization schedule (جدولة المصروفات المقدمة).
 * The total is spread in equal monthly installments; each installment posts
 * Dr expense / Cr prepaid account.
 */
class PrepaidSchedule extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CLOSED = 'closed';

    protected $table = 'accounting_prepaid_schedules';

    protected $fillable = [
        'entity_id',
        'name',
        'prepaid_account_id',
        'expense_account_id',
        'journal_id',
        'cost_center_id',
        'source_journal_entry_id',
        'total_amount',
        'start_date',
        'end_date',
        'months',
        'status',
        'closed_at',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'entity_id' => 'integer',
        'prepaid_account_id' => 'integer',
        'expense_account_id' => 'integer',
        'journal_id' => 'integer',
        'cost_center_id' => 'integer',
        'source_journal_entry_id' => 'integer',
        'total_amount' => 'decimal:4',
        'start_date' => 'date',
        'end_date' => 'date',
        'closed_at' => 'date',
        'months' => 'integer',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(PrepaidScheduleLine::class, 'schedule_id')->orderBy('seq');
    }

    public function prepaidAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'prepaid_account_id');
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'journal_id');
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class, 'cost_center_id');
    }

    public function sourceEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'source_journal_entry_id');
    }

    public function postedAmount(): float
    {
        return round((float) $this->lines->whereNotNull('journal_entry_id')->sum('amount'), 3);
    }

    public function remainingAmount(): float
    {
        return round((float) $this->total_amount - $this->postedAmount(), 3);
    }
}
