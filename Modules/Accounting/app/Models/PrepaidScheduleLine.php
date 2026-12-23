<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrepaidScheduleLine extends Model
{
    protected $table = 'accounting_prepaid_schedule_lines';

    protected $fillable = [
        'schedule_id',
        'seq',
        'period_date',
        'amount',
        'journal_entry_id',
        'posted_at',
    ];

    protected $casts = [
        'schedule_id' => 'integer',
        'seq' => 'integer',
        'period_date' => 'date',
        'amount' => 'decimal:4',
        'journal_entry_id' => 'integer',
        'posted_at' => 'datetime',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(PrepaidSchedule::class, 'schedule_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
