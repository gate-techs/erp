<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Accounting\Models\Account;

/** An item of the stock, or something without stock that only has a text and an income account. */
class SalesInvoiceItem extends Model
{
    protected $table = 'inventory_sales_invoice_items';

    protected $fillable = [
        'sales_invoice_id', 'item_id', 'description', 'income_account_id', 'quantity', 'unit_price', 'line_total', 'cost_amount',
    ];

    protected $casts = [
        'item_id' => 'integer',
        'income_account_id' => 'integer',
        'quantity' => 'decimal:4',
        'unit_price' => 'decimal:4',
        'line_total' => 'decimal:4',
        'cost_amount' => 'decimal:4',
    ];

    //------------------------------------------
    public function getTitleAttribute(): string
    {
        return $this->item?->name ?? $this->description ?? $this->incomeAccount?->name ?? '—';
    }

    //------------------------------------------
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id')->withTrashed();
    }

    //------------------------------------------
    public function incomeAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'income_account_id');
    }
}
