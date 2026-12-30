<?php

namespace Modules\Inventory\Repositories\Contracts;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Accounting\Models\JournalEntry;
use Modules\Inventory\Models\SalesInvoice;

interface SalesInvoiceRepositoryInterface
{
    public function transaction(Closure $work): mixed;

    /** Each row also has paid_amount. */
    public function page(array $filters, int $page): LengthAwarePaginator;

    /** @return array{count: int, sales: float, paid: float, left: float, drafts: int, drafts_amount: float} cancelled invoices are not in the sales */
    public function totals(array $filters): array;

    /** @return Collection<int, string> id => "code - name" of the income accounts of the invoices */
    public function incomeAccounts(?int $entityId): Collection;

    public function find(int $id): SalesInvoice;

    /** Locked until the transaction ends. */
    public function lock(int $id): SalesInvoice;

    public function lockByNumber(int $entityId, string $number): ?SalesInvoice;

    public function byNumber(int $entityId, string $number): ?SalesInvoice;

    public function ofEntry(int $entryId): ?SalesInvoice;

    public function create(array $data): SalesInvoice;

    public function update(SalesInvoice $invoice, array $data): SalesInvoice;

    public function replaceLines(SalesInvoice $invoice, array $lines): void;

    /** @param array<int, float> $costs by line id */
    public function saveCosts(SalesInvoice $invoice, array $costs): void;

    public function delete(SalesInvoice $invoice): void;

    public function nextNumber(int $entityId, string $prefix): string;

    /** Posted invoices with something left, those of the same customer, oldest first. Each has paid_amount. */
    public function openOf(SalesInvoice $invoice): Collection;

    /** @return Collection<int, SalesInvoice> posted invoices with something left, by number or customer */
    public function searchOpen(int $entityId, string $search, int $limit): Collection;

    public function paid(int $invoiceId): float;

    public function addReceipt(int $invoiceId, int $entryId, float $amount): void;

    public function deleteReceiptsOfEntry(int $entryId): void;

    /** The receivable account an invoice was posted on. */
    public function receivableAccountId(SalesInvoice $invoice): ?int;

    /** @return array<int, float> last price of each item by its id */
    public function lastPrices(int $entityId): array;

    /** @return array{income: array<int, int>, cost: array<int, int>} account by item id, as the item categories have them */
    public function categoryAccounts(int $entityId, ?array $itemIds = null): array;

    /** Movements the lines of the invoice made in the stock. */
    public function movements(SalesInvoice $invoice): Collection;

    /** @return Collection<int, JournalEntry> posted sales entries of the old books, with their lines */
    public function oldEntries(int $afterId, int $limit): Collection;

    /**
     * What came from the customers of the invoices of the old books, in entries that were not reversed.
     *
     * @return Collection<int, object> id, entity_id, narration, description, credit, customer_name
     */
    public function customerReceiptLines(): Collection;

    /** @return array<string, float> number => total of the posted invoices of a customer in the old books */
    public function oldInvoicesOf(int $entityId, string $customerName): array;

    /** @return Collection<string, int> "entity|number" => id */
    public function idsByNumber(): Collection;
}
