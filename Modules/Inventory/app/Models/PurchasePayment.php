<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\JournalEntry;

class PurchasePayment extends Model
{
    protected $table = 'inventory_purchase_payments';

    protected $fillable = [
        'purchase_invoice_id',
        'entity_id',
        'supplier_id',
        'payment_date',
        'amount',
        'payment_account_id',
        'journal_entry_id',
        'reference',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'purchase_invoice_id' => 'integer',
        'entity_id' => 'integer',
        'supplier_id' => 'integer',
        'payment_date' => 'date',
        'amount' => 'decimal:4',
        'payment_account_id' => 'integer',
        'journal_entry_id' => 'integer',
        'created_by' => 'integer',
    ];

    public function purchaseInvoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payment_account_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
