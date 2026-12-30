<?php

namespace Modules\Inventory\Http\Controllers;

use Modules\Inventory\Models\StockDocument;

/** Issue of stock, and transfer between the warehouses. */
class StockMovementController extends StockDocumentController
{
    protected const TYPES = StockDocument::MOVEMENTS;
    protected const SCREEN = 'inventory.movements';
}
