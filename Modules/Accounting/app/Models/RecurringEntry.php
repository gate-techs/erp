<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Accounting\Traits\AccountingAuditable;

class RecurringEntry extends Model
{
    use HasFactory, SoftDeletes, AccountingAuditable;

    protected $table = 'accounting_recurring_entries';

    protected $fillable = [
        'entity_id',
        'name',
        'narration',
        'rule_key',
        'debit_account_id',
        'credit_account_id',
        'journal_id',
        'amount',
        'currency',
        'frequency',
        'day_of_month',
        'start_date',
        'end_date',
        'next_run_date',
        'last_run_at',
        'auto_post',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'entity_id' => 'integer',
        'debit_account_id' => 'integer',
        'credit_account_id' => 'integer',
        'journal_id' => 'integer',
        'amount' => 'decimal:4',
        'day_of_month' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'next_run_date' => 'date',
        'last_run_at' => 'datetime',
        'auto_post' => 'boolean',
        'is_active' => 'boolean',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'entity_id');
    }

    public function debitAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'debit_account_id');
    }

    public function creditAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'credit_account_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'journal_id');
    }

    /**
     * The period key a run on this date produces: one entry per month.
     */
    public function periodKey(?string $date = null): string
    {
        $date = $date ?: ($this->next_run_date?->toDateString() ?? now()->toDateString());

        return 'RECUR-' . $this->id . '-' . substr($date, 0, 7);
    }
}
