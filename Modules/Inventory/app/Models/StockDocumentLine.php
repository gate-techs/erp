<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Accounting\Models\Account;

class StockDocumentLine extends Model
{
    protected $table = 'inventory_stock_document_lines';

    protected $fillable = [
        'stock_document_id', 'item_id', 'expense_account_id', 'quantity', 'system_quantity', 'counted_quantity',
        'unit_cost', 'amount', 'notes',
    ];

    protected $casts = [
        'stock_document_id' => 'integer',
        'item_id' => 'integer',
        'expense_account_id' => 'integer',
        'quantity' => 'decimal:4',
        'system_quantity' => 'decimal:4',
        'counted_quantity' => 'decimal:4',
        'unit_cost' => 'decimal:4',
        'amount' => 'decimal:4',
    ];

    //------------------------------------------
    public function document(): BelongsTo
    {
        return $this->belongsTo(StockDocument::class, 'stock_document_id');
    }

    //------------------------------------------
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id')->withTrashed();
    }

    //------------------------------------------
    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }
}
