<?php

namespace Modules\Inventory\Repositories;

use Illuminate\Database\Eloquent\Builder;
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
            $query->where('inventory_purchase_invoices.payment_status', $filters['payment_status']);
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
            'items.warehouse.translations',
            'items.expenseAccount.translations',
            'payments.paymentAccount.translations',
            'payments.journalEntry',
        ])->find($id);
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

    public function createPayment(array $data): PurchasePayment
    {
        return PurchasePayment::create($data);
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
