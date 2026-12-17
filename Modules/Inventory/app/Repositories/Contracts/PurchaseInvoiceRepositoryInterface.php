<?php

namespace Modules\Inventory\Repositories\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Inventory\Models\PurchaseInvoice;
use Modules\Inventory\Models\PurchasePayment;

interface PurchaseInvoiceRepositoryInterface
{
    public function getDataTableQuery(array $filters = []): Builder;

    public function findWithDetails(int $id): ?PurchaseInvoice;

    public function create(array $data): PurchaseInvoice;

    public function update(PurchaseInvoice $invoice, array $data): PurchaseInvoice;

    public function createItems(PurchaseInvoice $invoice, array $items): void;

    public function createPayment(array $data): PurchasePayment;

    public function invoiceNumberExists(int $entityId, string $number): bool;

    public function countForEntityWithTrashed(int $entityId): int;
}
