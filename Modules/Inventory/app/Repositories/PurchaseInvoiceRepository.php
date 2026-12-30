<?php

namespace Modules\Inventory\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\PurchaseInvoice;
use Modules\Inventory\Models\PurchaseInvoiceItem;
use Modules\Inventory\Models\PurchasePayment;
use Modules\Inventory\Repositories\Contracts\PurchaseInvoiceRepositoryInterface;

class PurchaseInvoiceRepository implements PurchaseInvoiceRepositoryInterface
{
    public function getDataTableQuery(array $filters = []): Builder
    {
        $query = PurchaseInvoice::query()->select('inventory_purchase_invoices.*');

        if (!empty($filters['entity_id'])) {
            $query->where('inventory_purchase_invoices.entity_id', (int) $filters['entity_id']);
        }

        if (!empty($filters['supplier_id'])) {
            $query->where('inventory_purchase_invoices.supplier_id', (int) $filters['supplier_id']);
        }

        if (!empty($filters['payment_type'])) {
            $query->where('inventory_purchase_invoices.payment_type', $filters['payment_type']);
        }

        if (!empty($filters['payment_status'])) {
            // A draft has no payments to speak of
            $query->posted()->where('inventory_purchase_invoices.payment_status', $filters['payment_status']);
        }

        if (!empty($filters['status'])) {
            $query->where('inventory_purchase_invoices.status', $filters['status']);
        }

        return $query;
    }

    public function findWithDetails(int $id): ?PurchaseInvoice
    {
        return PurchaseInvoice::with([
            'entity.translations',
            'supplier',
            'warehouse.translations',
            'costCenter.translations',
            'journalEntry',
            'discountJournalEntry',
            'items.item.translations',
            'items.item.assetCategory',
            'items.fixedAssets',
            'items.warehouse.translations',
            'items.expenseAccount.translations',
            'payments.paymentAccount.translations',
            'payments.journalEntry',
        ])->find($id);
    }

    public function lock(int $id): PurchaseInvoice
    {
        return PurchaseInvoice::lockForUpdate()->findOrFail($id);
    }

    public function create(array $data): PurchaseInvoice
    {
        return PurchaseInvoice::create($data);
    }

    public function update(PurchaseInvoice $invoice, array $data): PurchaseInvoice
    {
        $invoice->update($data);

        return $invoice->fresh();
    }

    public function createItems(PurchaseInvoice $invoice, array $items): void
    {
        $now = now();
        $rows = [];
        foreach ($items as $item) {
            $rows[] = array_merge($item, [
                'purchase_invoice_id' => $invoice->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (!empty($rows)) {
            PurchaseInvoiceItem::insert($rows);
        }
    }

    public function deleteItems(PurchaseInvoice $invoice): void
    {
        $invoice->items()->delete();
    }

    public function delete(PurchaseInvoice $invoice): void
    {
        $invoice->forceDelete();
    }

    public function fixedAssetItemIds(array $itemIds): array
    {
        return Item::whereIn('id', array_filter($itemIds))->where('is_fixed_asset', true)->pluck('id')->all();
    }

    public function assetCategoriesOfItems(array $itemIds): array
    {
        return Item::query()
            ->when($itemIds, fn ($q) => $q->whereIn('id', $itemIds))
            ->where('is_fixed_asset', true)
            ->whereNotNull('asset_category_id')
            ->pluck('asset_category_id', 'id')
            ->all();
    }

    public function updateItemCost(int $itemId, float $cost): void
    {
        Item::whereKey($itemId)->update(['cost_price' => $cost]);
    }

    public function createPayment(array $data): PurchasePayment
    {
        return PurchasePayment::create($data);
    }

    public function unpaidOf(int $entityId, int $supplierId): Collection
    {
        return PurchaseInvoice::query()
            ->posted()
            ->where('entity_id', $entityId)
            ->where('supplier_id', $supplierId)
            ->whereColumn('paid_amount', '<', 'total_amount')
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get();
    }

    public function lockByNumber(int $entityId, int $supplierId, string $number): ?PurchaseInvoice
    {
        return PurchaseInvoice::query()
            ->posted()
            ->where('entity_id', $entityId)
            ->where('supplier_id', $supplierId)
            ->where('invoice_number', $number)
            ->lockForUpdate()
            ->first();
    }

    public function paymentsOfEntry(int $journalEntryId): Collection
    {
        return PurchasePayment::query()->where('journal_entry_id', $journalEntryId)->get();
    }

    public function deletePayment(PurchasePayment $payment): void
    {
        $payment->delete();
    }

    public function invoiceNumberExists(int $entityId, string $number): bool
    {
        return PurchaseInvoice::withTrashed()
            ->where('entity_id', $entityId)
            ->where('invoice_number', $number)
            ->exists();
    }

    public function countForEntityWithTrashed(int $entityId): int
    {
        return PurchaseInvoice::withTrashed()->where('entity_id', $entityId)->count();
    }
}
