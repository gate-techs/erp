<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Accounting\Models\JournalEntry;

/** What a receipt entry paid of a sales invoice. */
class SalesReceipt extends Model
{
    protected $table = 'inventory_sales_receipts';

    protected $fillable = ['sales_invoice_id', 'journal_entry_id', 'amount'];

    protected $casts = [
        'sales_invoice_id' => 'integer',
        'journal_entry_id' => 'integer',
        'amount' => 'decimal:4',
    ];

    //------------------------------------------
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
