<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\FixedAsset;

class PurchaseInvoiceItem extends Model
{
    protected $table = 'inventory_purchase_invoice_items';

    protected $fillable = [
        'purchase_invoice_id',
        'item_id',
        'warehouse_id',
        'expense_account_id',
        'description',
        'quantity',
        'unit_price',
        'line_total',
    ];

    protected $casts = [
        'purchase_invoice_id' => 'integer',
        'item_id' => 'integer',
        'warehouse_id' => 'integer',
        'expense_account_id' => 'integer',
        'quantity' => 'decimal:4',
        'unit_price' => 'decimal:4',
        'line_total' => 'decimal:4',
    ];

    public function purchaseInvoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    /** The assets this line created when the invoice was posted. */
    public function fixedAssets(): HasMany
    {
        return $this->hasMany(FixedAsset::class, 'purchase_invoice_item_id');
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }
}
