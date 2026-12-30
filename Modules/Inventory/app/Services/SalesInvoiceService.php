<?php

namespace Modules\Inventory\Services;

use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Repositories\Contracts\VoucherRepositoryInterface;
use Modules\Accounting\Services\JournalEntryService;
use Modules\Accounting\Services\PostingRuleService;
use Modules\Inventory\Models\SalesInvoice;
use Modules\Inventory\Repositories\Contracts\SalesInvoiceRepositoryInterface;
use Modules\Inventory\Repositories\Contracts\StockRepositoryInterface;

/** Sales invoices: saved as drafts, then posted to the stock and the books. A receipt voucher collects them. */
class SalesInvoiceService
{
    public const MAX_LINES = 500;

    private const PER_PAGE = 50;

    private const PREFIX = 'SINV-';

    private const ROUNDING = 0.0005;

    public function __construct(
        protected SalesInvoiceRepositoryInterface $repository,
        protected SalesInvoicePlanService $plans,
        protected StockRepositoryInterface $stock,
        protected StockService $stockService,
        protected JournalEntryService $journalEntries,
        protected PostingRuleService $rules,
        protected VoucherRepositoryInterface $vouchers
    ) {}

    //------------------------------------------
    /** @return array<string, mixed> one page of invoices, with the totals of all of them */
    public function list(array $input, int $page): array
    {
        $filters = $this->filters($input);

        return [
            'filters' => $filters,
            'rows' => $this->repository->page($filters, $page),
            'totals' => $this->repository->totals($filters),
        ];
    }

    //------------------------------------------
    /** @return array<string, iterable<int|string, string>> */
    public function filterOptions(?int $entityId): array
    {
        return [
            'incomeAccounts' => $this->repository->incomeAccounts($entityId),
            'payments' => ['paid' => __('Paid'), 'partial' => __('Partially Paid'), 'unpaid' => __('Unpaid')],
            'statuses' => SalesInvoice::statusLabels(),
        ];
    }

    //------------------------------------------
    public function find(int $id): SalesInvoice
    {
        return $this->repository->find($id);
    }

    //------------------------------------------
    /** What posting the draft would do, and what stops it. */
    public function preview(SalesInvoice $invoice): array
    {
        return $this->plans->of($invoice);
    }

    //------------------------------------------
    /** The items of a warehouse, with the price and the income account a new line starts with. */
    public function items(int $entityId, int $warehouseId): array
    {
        $prices = $this->repository->lastPrices($entityId);
        $accounts = $this->repository->categoryAccounts($entityId)['income'];
        $default = $this->rules->getRule($entityId, PostingRuleService::RULE_SALES_INVOICE)?->credit_account_id;

        return array_map(fn (array $item) => [
            'id' => $item['id'],
            'code' => $item['code'],
            'name' => $item['name'],
            'unit' => $item['unit'],
            'quantity' => $item['quantity'],
            // The price list first, then the price it was last sold at
            'price' => $item['selling_price'] ?: ($prices[$item['id']] ?? null),
            'income_account_id' => $accounts[$item['id']] ?? $default,
        ], $this->stockService->itemsOfWarehouse($entityId, $warehouseId));
    }

    //------------------------------------------
    /** Saves a new draft, or the changes of one. */
    public function saveDraft(?int $id, int $entityId, array $data, ?int $userId): SalesInvoice
    {
        return $this->repository->transaction(function () use ($id, $entityId, $data, $userId) {
            $invoice = $id ? $this->lockedDraft($id) : null;

            if (! $this->vouchers->isInOpenYear($entityId, $data['invoice_date'])) {
                $this->refuse('invoice_date', __('The date is not in an open fiscal year.'));
            }

            $lines = $this->lines($entityId, $data['lines']);
            $hasItems = array_filter(array_column($lines, 'item_id')) !== [];
            $warehouse = $hasItems ? $this->stock->findWarehouse($entityId, (int) ($data['warehouse_id'] ?? 0)) : null;
            if ($hasItems && ! $warehouse) {
                $this->refuse('warehouse_id', __('Choose the warehouse the items leave.'));
            }

            $fields = [
                'invoice_date' => $data['invoice_date'],
                'customer_name' => trim($data['customer_name']),
                'student_id' => ($data['student_id'] ?? null) ?: null,
                'warehouse_id' => $warehouse?->id,
                'cost_center_id' => ($data['cost_center_id'] ?? null) ?: $warehouse?->cost_center_id,
                'total_amount' => round(array_sum(array_column($lines, 'line_total')), 3),
                'notes' => $data['notes'] ?? null,
                'updated_by' => $userId,
            ];
            if ($fields['total_amount'] <= 0) {
                $this->refuse('lines', __('The total of the invoice must be more than zero.'));
            }

            $invoice = $invoice
                ? $this->repository->update($invoice, $fields)
                : $this->repository->create($fields + [
                    'entity_id' => $entityId,
                    'invoice_number' => $this->repository->nextNumber($entityId, self::PREFIX . substr($data['invoice_date'], 0, 4) . '-'),
                    'status' => SalesInvoice::STATUS_DRAFT,
                    'created_by' => $userId,
                ]);
            $this->repository->replaceLines($invoice, $lines);

            return $invoice;
        });
    }

    //------------------------------------------
    public function deleteDraft(int $id): void
    {
        $this->repository->transaction(fn () => $this->repository->delete($this->lockedDraft($id)));
    }

    //------------------------------------------
    public function post(int $id, ?int $userId): void
    {
        $this->repository->transaction(function () use ($id, $userId) {
            $this->lockedDraft($id);
            $invoice = $this->repository->find($id);
            $plan = $this->plans->of($invoice, true);

            if (! $this->vouchers->isInOpenYear($invoice->entity_id, $invoice->invoice_date->toDateString())) {
                $plan['errors'][] = __('The date is not in an open fiscal year.');
            }
            if ($plan['errors']) {
                throw ValidationException::withMessages(['lines' => $plan['errors']]);
            }

            $this->stockService->save($plan['layers']);
            $this->stock->addMovements($plan['movements']);
            $this->repository->saveCosts($invoice, $plan['costs']);
            $this->repository->update($invoice, [
                'status' => SalesInvoice::STATUS_POSTED,
                'cost_amount' => $plan['cost'],
                'journal_entry_id' => $this->createEntry($invoice, $plan, $userId),
                'posted_by' => $userId,
                'posted_at' => now(),
                'updated_by' => $userId,
            ]);
        });
    }

    //------------------------------------------
    /** Reverses the entry of the invoice; undoEntry() then gives the items back to the stock. */
    public function cancel(int $id, string $date, string $reason, ?int $userId): void
    {
        $this->repository->transaction(function () use ($id, $date, $reason, $userId) {
            $invoice = $this->repository->lock($id);

            if ($invoice->status !== SalesInvoice::STATUS_POSTED || ! $invoice->journal_entry_id) {
                $this->refuse('status', __('Only a posted invoice can be cancelled.'));
            }
            if ($date < $invoice->invoice_date->toDateString()) {
                $this->refuse('entry_date', __('The date is before the date of the invoice.'));
            }
            if (! $this->vouchers->isInOpenYear($invoice->entity_id, $date)) {
                $this->refuse('entry_date', __('The date is not in an open fiscal year.'));
            }

            $this->journalEntries->reverse($invoice->journal_entry_id, ['entry_date' => $date, 'reason' => $reason], $userId);
        });
    }

    //------------------------------------------
    /** Runs inside the reversal of any entry, also one made on the journal entries screen. */
    public function undoEntry(JournalEntry $entry): void
    {
        if (! $invoice = $this->repository->ofEntry($entry->id)) {
            return;
        }
        if ($this->repository->paid($invoice->id) > 0) {
            $this->refuse('status', __('Invoice :number has receipts. Cancel them first.', ['number' => $invoice->invoice_number]));
        }

        $sold = $this->repository->movements($invoice);
        if ($sold->isNotEmpty()) {
            $method = $this->stockService->costMethod($invoice->entity_id);
            $stock = $this->stock->stockOf($sold->pluck('item_id')->unique()->all(), $sold->pluck('warehouse_id')->unique()->all(), true);
            $date = $entry->reversalEntry()->latest('id')->first()?->entry_date->toDateString() ?? today()->toDateString();
            $layers = [];

            foreach ($sold as $movement) {
                $key = "{$movement->item_id}|{$movement->warehouse_id}";
                $layers[$key] ??= $this->stockService->layers($stock[$key] ?? null, $method);
                $layers[$key]->receive(-(float) $movement->quantity, -(float) $movement->amount);
            }

            $this->stockService->save($layers);
            $this->stock->addMovements($sold->map(fn ($movement) => [
                'entity_id' => $movement->entity_id,
                'item_id' => $movement->item_id,
                'warehouse_id' => $movement->warehouse_id,
                'cost_center_id' => $movement->cost_center_id,
                'movement_date' => $date,
                'quantity' => -(float) $movement->quantity,
                'amount' => -(float) $movement->amount,
                'sales_invoice_item_id' => $movement->sales_invoice_item_id,
            ])->all());
        }

        $this->repository->update($invoice, ['status' => SalesInvoice::STATUS_CANCELLED]);
    }

    //------------------------------------------
    /** Invoices with something left, for the receipt voucher. */
    public function searchOpen(int $entityId, string $search): array
    {
        return ['results' => $this->repository->searchOpen($entityId, $search, 30)
            ->map(fn (SalesInvoice $invoice) => ['id' => $invoice->id, 'text' => "{$invoice->invoice_number} - {$invoice->customer_name}"])
            ->all()];
    }

    //------------------------------------------
    public function idOfNumber(int $entityId, ?string $number): ?int
    {
        return $number ? $this->repository->byNumber($entityId, $number)?->id : null;
    }

    //------------------------------------------
    /**
     * The customer of an invoice as a receipt voucher needs them: all what they still owe, this invoice first.
     *
     * @return array{party_name: string, account_id: ?int, cost_center_id: ?int, balance: float, documents: array<int, array>}|null
     */
    public function customerOf(int $entityId, int $invoiceId): ?array
    {
        $invoice = $this->repository->find($invoiceId);
        if ($invoice->entity_id !== $entityId || $invoice->status !== SalesInvoice::STATUS_POSTED) {
            return null;
        }

        $documents = $this->repository->openOf($invoice)
            ->sortByDesc(fn (SalesInvoice $open) => $open->id === $invoice->id)
            ->map(fn (SalesInvoice $open) => [
                'number' => $open->invoice_number,
                'label' => __('Sales Invoice'),
                'date' => $open->invoice_date->toDateString(),
                'due' => (float) $open->total_amount,
                'paid' => (float) $open->paid_amount,
                'left' => round($open->total_amount - $open->paid_amount, 3),
            ])->values()->all();

        return [
            'party_name' => $invoice->customer_name,
            'account_id' => $this->repository->receivableAccountId($invoice),
            'cost_center_id' => $invoice->cost_center_id,
            'balance' => round(array_sum(array_column($documents, 'left')), 3),
            'documents' => $documents,
        ];
    }

    //------------------------------------------
    /** What a posted receipt voucher paid. Runs inside the transaction that posts it. */
    public function recordReceipt(int $entityId, string $number, int $entryId, float $amount): void
    {
        $invoice = $this->repository->lockByNumber($entityId, $number);

        // It may have been cancelled, or paid by another voucher, since this one was written
        if (! $invoice || $invoice->status !== SalesInvoice::STATUS_POSTED
            || $amount > (float) $invoice->total_amount - $this->repository->paid($invoice->id) + self::ROUNDING) {
            $this->refuse('lines', __('The amount for :document is more than what is left of it.', ['document' => $number]));
        }

        $this->repository->addReceipt($invoice->id, $entryId, $amount);
    }

    //------------------------------------------
    public function removeReceiptsOf(int $entryId): void
    {
        $this->repository->deleteReceiptsOfEntry($entryId);
    }

    //------------------------------------------
    private function createEntry(SalesInvoice $invoice, array $plan, ?int $userId): int
    {
        $narration = implode(' — ', array_filter([
            __('Sales Invoice') . " {$invoice->invoice_number}",
            $invoice->customer_name,
            trim((string) $invoice->notes),
        ]));

        return $this->journalEntries->create([
            'entity_id' => $invoice->entity_id,
            'journal_id' => $plan['rule']->journal_id,
            'entry_date' => $invoice->invoice_date->toDateString(),
            'accounting_date' => $invoice->invoice_date->toDateString(),
            // The reports and the receipts know the invoice by it
            'reference' => $invoice->invoice_number,
            'entry_type' => JournalEntryType::SALES_INVOICE->value,
            'narration' => $narration,
            // Its receipts are posted against it, so it does not wait as a draft
            'post_immediately' => true,
        ], array_map(fn (array $line, int $order) => $line + [
            'description' => $narration,
            'line_order' => $order + 1,
        ], $plan['entry'], array_keys($plan['entry'])), $userId)->id;
    }

    //------------------------------------------
    private function lockedDraft(int $id): SalesInvoice
    {
        $invoice = $this->repository->lock($id);

        if (! $invoice->isDraft()) {
            $this->refuse('status', __('This invoice is already posted, so it cannot be changed.'));
        }

        return $invoice;
    }

    //------------------------------------------
    private function lines(int $entityId, array $lines): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map(fn (array $line) => (int) ($line['item_id'] ?? 0), $lines))));
        if (count($this->stock->stockItemIds($itemIds)) !== count($itemIds)) {
            $this->refuse('lines', __('An item of the lines was not found, or is a fixed asset that has no stock.'));
        }

        $accountIds = array_values(array_unique(array_filter(array_map(fn (array $line) => (int) ($line['income_account_id'] ?? 0), $lines))));
        if (array_diff($accountIds, $this->stock->postingAccountIds($entityId, $accountIds))) {
            $this->refuse('lines', __('An account of the lines cannot be used in this entity.'));
        }

        return array_map(function (array $line) {
            $itemId = (int) ($line['item_id'] ?? 0) ?: null;
            $description = trim((string) ($line['description'] ?? '')) ?: null;
            if (! $itemId && ! $description) {
                $this->refuse('lines', __('Write what each line without an item is for.'));
            }

            $quantity = round((float) $line['quantity'], 3);
            $price = round((float) $line['unit_price'], 3);

            return [
                'item_id' => $itemId,
                'description' => $description,
                'income_account_id' => (int) ($line['income_account_id'] ?? 0) ?: null,
                'quantity' => $quantity,
                'unit_price' => $price,
                'line_total' => round($quantity * $price, 3),
            ];
        }, array_values($lines));
    }

    //------------------------------------------
    private function filters(array $input): array
    {
        $oneOf = fn (string $key, array $values) => in_array($input[$key] ?? null, $values, true) ? $input[$key] : null;
        $id = fn (string $key) => ! empty($input[$key]) ? (int) $input[$key] : null;
        $date = fn (string $key) => ! empty($input[$key]) ? Carbon::parse($input[$key])->toDateString() : null;

        return [
            'entity_id' => $id('entity_id'),
            'from_date' => $date('from_date'),
            'to_date' => $date('to_date'),
            'cost_center_id' => $id('cost_center_id'),
            'income_account_id' => $id('income_account_id'),
            'payment' => $oneOf('payment', ['paid', 'partial', 'unpaid']),
            'status' => $oneOf('status', array_keys(SalesInvoice::statusLabels())),
            'search' => trim((string) ($input['search'] ?? '')),
            'per_page' => self::PER_PAGE,
        ];
    }

    //------------------------------------------
    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
