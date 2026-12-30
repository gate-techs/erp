<?php

namespace Modules\Inventory\Repositories\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Inventory\Models\PurchaseInvoice;
use Modules\Inventory\Models\PurchasePayment;

interface PurchaseInvoiceRepositoryInterface
{
    public function getDataTableQuery(array $filters = []): Builder;

    public function findWithDetails(int $id): ?PurchaseInvoice;

    /** The invoice, locked until the transaction ends. */
    public function lock(int $id): PurchaseInvoice;

    public function create(array $data): PurchaseInvoice;

    public function update(PurchaseInvoice $invoice, array $data): PurchaseInvoice;

    public function createItems(PurchaseInvoice $invoice, array $items): void;

    public function deleteItems(PurchaseInvoice $invoice): void;

    /** Removes the invoice and its lines for good, so its number is free again. */
    public function delete(PurchaseInvoice $invoice): void;

    /** The given items that are fixed assets. */
    public function fixedAssetItemIds(array $itemIds): array;

    /** Item id => asset category id, of the given items or of all of them. */
    public function assetCategoriesOfItems(array $itemIds): array;

    /** Keeps the last price an item was bought at. */
    public function updateItemCost(int $itemId, float $cost): void;

    public function createPayment(array $data): PurchasePayment;

    /** @return Collection<int, PurchaseInvoice> posted invoices of the supplier that are not fully paid, oldest first */
    public function unpaidOf(int $entityId, int $supplierId): Collection;

    /** The posted invoice, locked until the transaction ends. */
    public function lockByNumber(int $entityId, int $supplierId, string $number): ?PurchaseInvoice;

    /** @return Collection<int, PurchasePayment> */
    public function paymentsOfEntry(int $journalEntryId): Collection;

    public function deletePayment(PurchasePayment $payment): void;

    public function invoiceNumberExists(int $entityId, string $number): bool;

    public function countForEntityWithTrashed(int $entityId): int;
}
