<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

/** A quantity that entered (positive) or left (negative) a warehouse, with its cost. */
class StockMovement extends Model
{
    protected $table = 'inventory_stock_movements';

    protected $fillable = [
        'entity_id', 'item_id', 'warehouse_id', 'cost_center_id', 'movement_date', 'quantity', 'amount',
        'purchase_invoice_item_id', 'stock_document_line_id', 'sales_invoice_item_id',
    ];

    protected $casts = [
        'entity_id' => 'integer',
        'item_id' => 'integer',
        'warehouse_id' => 'integer',
        'cost_center_id' => 'integer',
        'movement_date' => 'date',
        'quantity' => 'decimal:4',
        'amount' => 'decimal:4',
        'purchase_invoice_item_id' => 'integer',
        'stock_document_line_id' => 'integer',
        'sales_invoice_item_id' => 'integer',
    ];
}
