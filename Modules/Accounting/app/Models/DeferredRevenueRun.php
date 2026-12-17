<?php

namespace Modules\Accounting\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeferredRevenueRun extends Model
{
    use HasFactory;

    protected $table = 'accounting_deferred_revenue_runs';

    protected $fillable = [
        'rule_id',
        'entity_id',
        'journal_entry_id',
        'period_key',
        'recognition_date',
        'installment_index',
        'total_installments',
        'deferred_balance_before',
        'recognized_amount',
        'status',
        'trigger_source',
        'notes',
        'executed_by',
    ];

    protected $casts = [
        'rule_id' => 'integer',
        'entity_id' => 'integer',
        'journal_entry_id' => 'integer',
        'recognition_date' => 'date',
        'installment_index' => 'integer',
        'total_installments' => 'integer',
        'deferred_balance_before' => 'decimal:4',
        'recognized_amount' => 'decimal:4',
        'executed_by' => 'integer',
    ];

    //--------------------------------------------------
    // Relationships
    //--------------------------------------------------

    public function rule(): BelongsTo
    {
        return $this->belongsTo(DeferredRevenueRule::class, 'rule_id');
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'entity_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function executor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by');
    }
}
