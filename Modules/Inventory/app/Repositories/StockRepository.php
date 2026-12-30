<?php

namespace Modules\Inventory\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\AccountType;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Models\Account;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemStock;
use Modules\Inventory\Models\PurchaseInvoice;
use Modules\Inventory\Models\StockDocument;
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Repositories\Contracts\StockRepositoryInterface;

class StockRepository implements StockRepositoryInterface
{
    private const CHUNK = 500;

    //------------------------------------------
    public function warehouses(int $entityId, array $alwaysIncludeIds = []): Collection
    {
        return Warehouse::with('translations')
            ->where('entity_id', $entityId)
            ->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', array_filter($alwaysIncludeIds)))
            ->orderBy('id')
            ->get();
    }

    //------------------------------------------
    public function warehouseNames(): array
    {
        return Warehouse::withTrashed()->with('translations')->get()->pluck('name', 'id')->all();
    }

    //------------------------------------------
    public function findWarehouse(int $entityId, int $warehouseId): ?Warehouse
    {
        return Warehouse::where('entity_id', $entityId)->where('status', 'active')->find($warehouseId);
    }

    //------------------------------------------
    public function itemsOfWarehouse(int $warehouseId): Collection
    {
        $stock = ItemStock::where('warehouse_id', $warehouseId)->get()->keyBy('item_id');

        return Item::with(['translations', 'unit.translations', 'category.translations'])
            ->where('is_fixed_asset', false)
            ->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $stock->where('quantity', '>', 0)->keys()))
            ->orderBy('code')
            ->get()
            ->toBase()
            ->map(fn (Item $item) => (object) [
                'id' => $item->id,
                'code' => $item->code,
                'name' => $item->name ?? $item->translate('ar')?->name ?? $item->code,
                'unit' => $item->unit?->name,
                'category_id' => $item->category_id,
                'category' => $item->category?->name,
                'last_cost' => (float) $item->cost_price,
                'selling_price' => (float) $item->selling_price,
                'quantity' => (float) ($stock->get($item->id)?->quantity ?? 0),
                'cost_layers' => $stock->get($item->id)?->cost_layers ?? [],
            ]);
    }

    //------------------------------------------
    public function stockItemIds(array $itemIds): array
    {
        return Item::whereIn('id', $itemIds)->where('is_fixed_asset', false)->pluck('id')->all();
    }

    //------------------------------------------
    public function stockOf(array $itemIds, array $warehouseIds, bool $lock = false): array
    {
        $itemIds = array_values(array_unique($itemIds));

        if ($lock) {
            $rows = [];
            foreach ($warehouseIds as $warehouseId) {
                foreach ($itemIds as $itemId) {
                    $rows[] = ['item_id' => $itemId, 'warehouse_id' => $warehouseId, 'quantity' => 0, 'created_at' => now(), 'updated_at' => now()];
                }
            }
            foreach (array_chunk($rows, self::CHUNK) as $chunk) {
                ItemStock::insertOrIgnore($chunk);
            }
        }

        return ItemStock::whereIn('item_id', $itemIds)
            ->whereIn('warehouse_id', $warehouseIds)
            ->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get()
            ->toBase()
            ->mapWithKeys(fn (ItemStock $stock) => ["{$stock->item_id}|{$stock->warehouse_id}" => [
                'quantity' => (float) $stock->quantity,
                'cost_layers' => $stock->cost_layers ?? [],
            ]])
            ->all();
    }

    //------------------------------------------
    public function saveStock(int $itemId, int $warehouseId, float $quantity, array $costLayers): void
    {
        ItemStock::where('item_id', $itemId)->where('warehouse_id', $warehouseId)->update([
            'quantity' => $quantity,
            'cost_layers' => json_encode($costLayers),
        ]);
    }

    //------------------------------------------
    public function addMovements(array $rows): void
    {
        $now = now();

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            StockMovement::insert(array_map(fn (array $row) => $row + ['created_at' => $now, 'updated_at' => $now], $chunk));
        }
    }

    //------------------------------------------
    public function inventoryAccounts(int $entityId, array $itemIds, array $warehouseIds): array
    {
        $own = Account::where('entity_id', $entityId)->where('account_type', AccountType::ASSET->value)->select('id');

        $byCategory = DB::table('items')
            ->join('item_categories', 'item_categories.id', '=', 'items.category_id')
            ->whereIn('items.id', $itemIds)
            ->whereIn('item_categories.account_id', $own)
            ->pluck('item_categories.account_id', 'items.id')
            ->all();
        $byItem = DB::table('items')->whereIn('id', $itemIds)->whereIn('account_id', $own)->pluck('account_id', 'id')->all();

        return [
            'items' => $byItem + $byCategory,
            'warehouses' => DB::table('warehouses')->whereIn('id', $warehouseIds)->whereIn('account_id', $own)->pluck('account_id', 'id')->all(),
        ];
    }

    //------------------------------------------
    public function expenseAccounts(int $entityId, array $itemIds): array
    {
        return DB::table('items')
            ->join('inventory_category_accounts as category', 'category.item_category_id', '=', 'items.category_id')
            ->where('category.entity_id', $entityId)
            ->whereIn('items.id', $itemIds)
            ->whereNotNull('category.expense_account_id')
            ->pluck('category.expense_account_id', 'items.id')
            ->all();
    }

    //------------------------------------------
    public function postingAccountIds(int $entityId, array $accountIds): array
    {
        return Account::where('entity_id', $entityId)->posting()->active()->whereIn('id', $accountIds)->pluck('id')->all();
    }

    //------------------------------------------
    public function assetAccountIds(array $accountIds): array
    {
        return Account::whereIn('id', $accountIds)->where('account_type', AccountType::ASSET->value)->pluck('id')->all();
    }

    //------------------------------------------
    public function itemsWithOpening(int $warehouseId, array $itemIds): array
    {
        return DB::table('inventory_stock_document_lines as line')
            ->join('inventory_stock_documents as document', 'document.id', '=', 'line.stock_document_id')
            ->where('document.type', StockDocument::TYPE_OPENING)
            ->where('document.status', StockDocument::STATUS_POSTED)
            ->where('document.warehouse_id', $warehouseId)
            ->whereIn('line.item_id', $itemIds)
            ->distinct()
            ->pluck('line.item_id')
            ->all();
    }

    //------------------------------------------
    public function accountBalance(int $accountId, string $date): float
    {
        return (float) DB::table('journal_entry_lines as line')
            ->join('journal_entries as entry', 'entry.id', '=', 'line.journal_entry_id')
            ->whereNull('entry.deleted_at')
            ->where('entry.status', JournalEntryStatus::POSTED->value)
            ->where('entry.entry_date', '<=', $date)
            ->where('line.account_id', $accountId)
            ->selectRaw('COALESCE(SUM(line.debit - line.credit), 0) as balance')
            ->value('balance');
    }

    //------------------------------------------
    public function cardMovements(array $filters): Collection
    {
        return StockMovement::query()
            ->leftJoin('inventory_stock_document_lines as line', 'line.id', '=', 'inventory_stock_movements.stock_document_line_id')
            ->leftJoin('inventory_stock_documents as document', 'document.id', '=', 'line.stock_document_id')
            ->leftJoin('inventory_issue_reasons as reason', 'reason.id', '=', 'document.issue_reason_id')
            ->leftJoin('inventory_purchase_invoice_items as bought', 'bought.id', '=', 'inventory_stock_movements.purchase_invoice_item_id')
            ->leftJoin('inventory_purchase_invoices as invoice', 'invoice.id', '=', 'bought.purchase_invoice_id')
            ->leftJoin('inventory_suppliers as supplier', 'supplier.id', '=', 'invoice.supplier_id')
            ->leftJoin('inventory_sales_invoice_items as sold', 'sold.id', '=', 'inventory_stock_movements.sales_invoice_item_id')
            ->leftJoin('inventory_sales_invoices as sale', 'sale.id', '=', 'sold.sales_invoice_id')
            ->when($filters['entity_id'], fn ($q, $id) => $q->where('inventory_stock_movements.entity_id', $id))
            ->when($filters['item_id'], fn ($q, $id) => $q->where('inventory_stock_movements.item_id', $id))
            ->when($filters['warehouse_id'], fn ($q, $id) => $q->where('inventory_stock_movements.warehouse_id', $id))
            ->when($filters['cost_center_id'], fn ($q, $id) => $q->where('inventory_stock_movements.cost_center_id', $id))
            ->where('inventory_stock_movements.movement_date', '<=', $filters['to_date'])
            ->orderBy('inventory_stock_movements.movement_date')
            ->orderBy('inventory_stock_movements.id')
            ->toBase()
            ->get([
                'inventory_stock_movements.item_id', 'inventory_stock_movements.warehouse_id',
                'inventory_stock_movements.movement_date as date', 'inventory_stock_movements.quantity', 'inventory_stock_movements.amount',
                'document.id as document_id', 'document.type', 'document.number', 'document.recipient',
                'document.warehouse_id as from_warehouse_id', 'document.to_warehouse_id',
                'reason.name_ar as reason_ar', 'reason.name_en as reason_en',
                'invoice.id as invoice_id', 'invoice.invoice_number', 'supplier.name as supplier',
                'sale.id as sale_id', 'sale.invoice_number as sale_number', 'sale.customer_name as customer',
            ]);
    }

    //------------------------------------------
    public function cardOldPurchases(array $filters): Collection
    {
        return PurchaseInvoice::query()
            ->posted()
            ->join('inventory_purchase_invoice_items as line', 'line.purchase_invoice_id', '=', 'inventory_purchase_invoices.id')
            ->leftJoin('inventory_suppliers as supplier', 'supplier.id', '=', 'inventory_purchase_invoices.supplier_id')
            ->leftJoin('inventory_stock_movements as movement', 'movement.purchase_invoice_item_id', '=', 'line.id')
            ->whereNull('movement.id')
            ->when($filters['entity_id'], fn ($q, $id) => $q->where('inventory_purchase_invoices.entity_id', $id))
            ->when($filters['item_id'], fn ($q, $id) => $q->where('line.item_id', $id))
            ->when($filters['warehouse_id'], fn ($q, $id) => $q->where('line.warehouse_id', $id))
            ->when($filters['cost_center_id'], fn ($q, $id) => $q->where('inventory_purchase_invoices.cost_center_id', $id))
            ->where('inventory_purchase_invoices.invoice_date', '<=', $filters['to_date'])
            ->orderBy('inventory_purchase_invoices.invoice_date')
            ->orderBy('line.id')
            ->toBase()
            ->get([
                'line.item_id', 'line.warehouse_id', 'inventory_purchase_invoices.invoice_date as date', 'line.quantity', 'line.line_total as amount',
                'line.unit_price', 'inventory_purchase_invoices.id as invoice_id', 'inventory_purchase_invoices.invoice_number', 'supplier.name as supplier',
            ]);
    }

    //------------------------------------------
    public function recordedStock(array $filters): array
    {
        return ItemStock::query()
            ->when($filters['item_id'], fn ($q, $id) => $q->where('item_stock.item_id', $id))
            ->when($filters['warehouse_id'], fn ($q, $id) => $q->where('item_stock.warehouse_id', $id))
            ->when($filters['entity_id'], fn ($q, $id) => $q->whereIn('item_stock.warehouse_id', Warehouse::withTrashed()->where('entity_id', $id)->select('warehouses.id')))
            ->groupBy('item_stock.item_id')
            ->selectRaw('item_stock.item_id, SUM(item_stock.quantity) as quantity')
            ->pluck('quantity', 'item_id')
            ->map(fn ($quantity) => (float) $quantity)
            ->all();
    }
}
