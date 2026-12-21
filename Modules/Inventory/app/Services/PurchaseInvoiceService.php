<?php

namespace Modules\Inventory\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Enums\JournalType;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Services\JournalEntryService;
use Modules\Accounting\Services\PostingRuleService;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemStock;
use Modules\Inventory\Models\PurchaseInvoice;
use Modules\Inventory\Models\PurchasePayment;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Repositories\Contracts\PurchaseInvoiceRepositoryInterface;

class PurchaseInvoiceService
{
    public function __construct(
        protected PurchaseInvoiceRepositoryInterface $repository,
        protected PostingRuleService $postingRuleService,
        protected JournalEntryService $journalEntryService
    ) {}

    public function getDataTableQuery(array $filters = []): Builder
    {
        return $this->repository->getDataTableQuery($filters);
    }

    public function findWithDetails(int $id): PurchaseInvoice
    {
        $invoice = $this->repository->findWithDetails($id);
        if (!$invoice) {
            abort(404, __('Purchase invoice not found.'));
        }

        return $invoice;
    }

    public function generateNextNumber(int $entityId): string
    {
        $year = now()->format('Y');
        $count = $this->repository->countForEntityWithTrashed($entityId) + 1;
        do {
            $num = 'PUR-' . $year . '-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $exists = $this->repository->invoiceNumberExists($entityId, $num);
            $count++;
        } while ($exists);

        return $num;
    }

    public function createInvoice(array $data, array $items, ?int $userId = null): PurchaseInvoice
    {
        if (empty($items)) {
            throw ValidationException::withMessages([
                'items' => [__('Please add at least one item to the purchase invoice.')],
            ]);
        }

        return DB::transaction(function () use ($data, $items, $userId) {
            $entityId = (int) $data['entity_id'];
            $supplierId = !empty($data['supplier_id']) ? (int) $data['supplier_id'] : null;
            $supplier = $supplierId ? Supplier::findOrFail($supplierId) : null;
            $supplierName = $supplier?->name ?? __('Cash Supplier');
            $partnerType = $supplier ? Supplier::class : null;
            $userId = $userId ?? auth()->id();
            $paymentType = $data['payment_type'] ?? 'credit';
            if ($paymentType === 'credit' && !$supplier) {
                throw ValidationException::withMessages([
                    'supplier_id' => [__('Supplier is required for credit purchase invoices.')],
                ]);
            }
            $defaultWarehouseId = !empty($data['warehouse_id']) ? (int) $data['warehouse_id'] : null;

            $normalizedItems = [];
            $subtotal = 0.0;

            foreach ($items as $raw) {
                $qty = round((float) ($raw['quantity'] ?? 0), 4);
                $price = round((float) ($raw['unit_price'] ?? 0), 4);
                if ($qty <= 0 || $price < 0) {
                    continue;
                }
                $lineTotal = round($qty * $price, 4);
                $subtotal = round($subtotal + $lineTotal, 4);

                $normalizedItems[] = [
                    'item_id' => !empty($raw['item_id']) ? (int) $raw['item_id'] : null,
                    'warehouse_id' => !empty($raw['warehouse_id']) ? (int) $raw['warehouse_id'] : $defaultWarehouseId,
                    'expense_account_id' => !empty($raw['expense_account_id']) ? (int) $raw['expense_account_id'] : null,
                    'description' => $raw['description'] ?? null,
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'line_total' => $lineTotal,
                ];
            }

            // Lines the user left without an account get the default (item → category → warehouse).
            $defaults = $this->defaultLineAccounts(array_column($normalizedItems, 'item_id'), array_column($normalizedItems, 'warehouse_id'));
            foreach ($normalizedItems as &$line) {
                $line['expense_account_id'] ??= $this->resolveLineAccount($line['item_id'], $line['warehouse_id'], $defaults);
            }
            unset($line);

            if (empty($normalizedItems) || $subtotal <= 0) {
                throw ValidationException::withMessages([
                    'items' => [__('Invoice total must be greater than zero.')],
                ]);
            }

            $discount = round((float) ($data['discount_amount'] ?? 0), 4);
            if ($discount < 0 || $discount >= $subtotal) {
                throw ValidationException::withMessages([
                    'discount_amount' => [__('Discount must be less than the invoice subtotal.')],
                ]);
            }

            $totalAmount = round($subtotal - $discount, 4);
            $isCash = $paymentType === 'cash';

            $invoice = $this->repository->create([
                'entity_id' => $entityId,
                'supplier_id' => $supplierId,
                'warehouse_id' => $defaultWarehouseId,
                'cost_center_id' => !empty($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                'invoice_number' => !empty($data['invoice_number']) ? $data['invoice_number'] : $this->generateNextNumber($entityId),
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'] ?? null,
                'payment_type' => $paymentType,
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'total_amount' => $totalAmount,
                'paid_amount' => $isCash ? $totalAmount : 0,
                'payment_status' => $isCash ? 'paid' : 'unpaid',
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            $this->repository->createItems($invoice, $normalizedItems);

            // 1. Update Inventory Stock quantities for inventory items
            foreach ($normalizedItems as $line) {
                if ($line['item_id'] && $line['warehouse_id']) {
                    $stock = ItemStock::firstOrCreate(
                        [
                            'item_id' => $line['item_id'],
                            'warehouse_id' => $line['warehouse_id'],
                        ],
                        ['quantity' => 0]
                    );
                    $stock->increment('quantity', $line['quantity']);

                    if ($line['unit_price'] > 0) {
                        Item::where('id', $line['item_id'])->update(['cost_price' => $line['unit_price']]);
                    }
                }
            }

            // 2. Generate Accounting Journal Entry using Account Routing Settings
            $ruleKey = $isCash
                ? PostingRuleService::RULE_PURCHASE_CASH
                : PostingRuleService::RULE_PURCHASE_CREDIT;

            $mainRule = $this->postingRuleService->getRule($entityId, $ruleKey);
            $discountRule = $discount > 0
                ? $this->postingRuleService->getRule($entityId, PostingRuleService::RULE_PURCHASE_DISCOUNT)
                : null;

            if (!$mainRule || !$mainRule->is_active || !$mainRule->debit_account_id || !$mainRule->credit_account_id) {
                // Never save a purchase invoice that moves stock but leaves the books untouched.
                throw ValidationException::withMessages([
                    'posting_rule' => __('The purchase posting rule is not configured or inactive. Set the inventory and supplier/cash accounts in Accounting Routing Settings before saving invoices.'),
                ]);
            }

            if ($discount > 0 && (!$discountRule || !$discountRule->is_active || !$discountRule->debit_account_id || !$discountRule->credit_account_id)) {
                throw ValidationException::withMessages([
                    'posting_rule' => __('This invoice has a discount but the purchase discount posting rule is not configured or inactive.'),
                ]);
            }

            {
                $journal = $this->resolveJournal($entityId, $mainRule->journal_id, JournalType::PURCHASE);

                if (!$journal) {
                    throw ValidationException::withMessages([
                        'posting_rule' => __('No active purchase journal was found for this entity, so the invoice cannot be posted.'),
                    ]);
                }

                {
                    // Credit side: the account chosen on the invoice, else the posting rule.
                    $creditAccountId = !empty($data['credit_account_id'])
                        ? (int) $data['credit_account_id']
                        : (($isCash && !empty($data['payment_account_id']))
                            ? (int) $data['payment_account_id']
                            : $mainRule->credit_account_id);

                    $narration = __('Purchase Invoice :number — :supplier', [
                        'number' => $invoice->invoice_number,
                        'supplier' => $supplierName,
                    ]);
                    if (!empty(trim((string) ($invoice->notes ?? '')))) {
                        $narration .= ' | ' . trim((string) $invoice->notes);
                    }

                    // Group debit amounts by account (inventory default vs direct expense lines)
                    $debitBuckets = [];
                    foreach ($normalizedItems as $line) {
                        $debitAccId = $line['expense_account_id'] ?: $mainRule->debit_account_id;
                        $debitBuckets[$debitAccId] = round(($debitBuckets[$debitAccId] ?? 0) + $line['line_total'], 4);
                    }

                    $entryLines = [];
                    $order = 1;

                    // If cash purchase with active discount rule: single balanced entry (Dr Inventory subtotal, Cr Cash net, Cr Discount Income)
                    // If credit purchase: main entry records full subtotal (Dr Inventory subtotal, Cr Supplier subtotal) and discount gets its own entry (Dr Supplier, Cr Discount Income)
                    $useDiscountEntrySeparately = !$isCash && $discount > 0 && $discountRule && $discountRule->is_active && $discountRule->debit_account_id && $discountRule->credit_account_id;
                    $useCashDiscountCredit = $isCash && $discount > 0 && $discountRule && $discountRule->is_active && $discountRule->credit_account_id;

                    if (!$useDiscountEntrySeparately && !$useCashDiscountCredit && $discount > 0) {
                        // Fallback when discount rule is disabled: net debit = totalAmount
                        $scale = $totalAmount / $subtotal;
                        $running = 0.0;
                        $keys = array_keys($debitBuckets);
                        $lastKey = end($keys);
                        foreach ($debitBuckets as $accId => $amt) {
                            $scaled = ($accId === $lastKey) ? round($totalAmount - $running, 4) : round($amt * $scale, 4);
                            $running = round($running + $scaled, 4);
                            $debitBuckets[$accId] = $scaled;
                        }
                    }

                    foreach ($debitBuckets as $accId => $amt) {
                        if ($amt <= 0) continue;
                        $entryLines[] = [
                            'account_id' => $accId,
                            'cost_center_id' => $invoice->cost_center_id,
                            'partner_id' => $supplier?->id,
                            'partner_type' => $partnerType,
                            'partner_name' => $supplierName,
                            'description' => $narration,
                            'debit' => $amt,
                            'credit' => 0,
                            'line_order' => $order++,
                        ];
                    }

                    $creditAmount = ($useDiscountEntrySeparately) ? $subtotal : $totalAmount;
                    $entryLines[] = [
                        'account_id' => $creditAccountId,
                        'cost_center_id' => $invoice->cost_center_id,
                        'partner_id' => $supplier?->id,
                        'partner_type' => $partnerType,
                        'partner_name' => $supplierName,
                        'description' => $narration,
                        'debit' => 0,
                        'credit' => $creditAmount,
                        'line_order' => $order++,
                    ];

                    if ($useCashDiscountCredit) {
                        $entryLines[] = [
                            'account_id' => $discountRule->credit_account_id,
                            'cost_center_id' => $invoice->cost_center_id,
                            'partner_id' => $supplier?->id,
                            'partner_type' => $partnerType,
                            'partner_name' => $supplierName,
                            'description' => __('Earned discount on :number', ['number' => $invoice->invoice_number]),
                            'debit' => 0,
                            'credit' => $discount,
                            'line_order' => $order++,
                        ];
                    }

                    $mainEntry = $this->journalEntryService->create([
                        'entity_id' => $entityId,
                        'journal_id' => $journal->id,
                        'entry_date' => $invoice->invoice_date->toDateString(),
                        'accounting_date' => $invoice->invoice_date->toDateString(),
                        'reference' => $invoice->invoice_number,
                        'entry_type' => JournalEntryType::VENDOR_BILL->value,
                        'narration' => $narration,
                        'post_immediately' => $mainRule->auto_post,
                    ], $entryLines, $userId);

                    $updateData = ['journal_entry_id' => $mainEntry->id];

                    // Separate Discount Journal Entry for Credit Purchases
                    if ($useDiscountEntrySeparately) {
                        $discJournal = $this->resolveJournal($entityId, $discountRule->journal_id, JournalType::PURCHASE) ?? $journal;
                        $discNarration = __('Earned Purchase Discount :number — :supplier', [
                            'number' => $invoice->invoice_number,
                            'supplier' => $supplierName,
                        ]);
                        if (!empty(trim((string) ($invoice->notes ?? '')))) {
                            $discNarration .= ' | ' . trim((string) $invoice->notes);
                        }

                        $discEntry = $this->journalEntryService->create([
                            'entity_id' => $entityId,
                            'journal_id' => $discJournal->id,
                            'entry_date' => $invoice->invoice_date->toDateString(),
                            'accounting_date' => $invoice->invoice_date->toDateString(),
                            'reference' => 'DISC-' . $invoice->invoice_number,
                            'entry_type' => JournalEntryType::VENDOR_BILL->value,
                            'narration' => $discNarration,
                            'post_immediately' => $discountRule->auto_post,
                        ], [
                            [
                                'account_id' => $discountRule->debit_account_id,
                                'cost_center_id' => $invoice->cost_center_id,
                                'partner_id' => $supplier?->id,
                                'partner_type' => $partnerType,
                                'partner_name' => $supplierName,
                                'description' => $discNarration,
                                'debit' => $discount,
                                'credit' => 0,
                                'line_order' => 1,
                            ],
                            [
                                'account_id' => $discountRule->credit_account_id,
                                'cost_center_id' => $invoice->cost_center_id,
                                'partner_id' => $supplier?->id,
                                'partner_type' => $partnerType,
                                'partner_name' => $supplierName,
                                'description' => $discNarration,
                                'debit' => 0,
                                'credit' => $discount,
                                'line_order' => 2,
                            ],
                        ], $userId);

                        $updateData['discount_journal_entry_id'] = $discEntry->id;
                    }

                    $invoice = $this->repository->update($invoice, $updateData);
                }
            }

            return $this->findWithDetails($invoice->id);
        });
    }

    public function registerPayment(PurchaseInvoice $invoice, array $data, ?int $userId = null): PurchasePayment
    {
        $amount = round((float) $data['amount'], 4);
        $remaining = $invoice->remaining_amount;

        if ($amount <= 0 || $amount > $remaining + 0.0001) {
            throw ValidationException::withMessages([
                'amount' => [__('Payment amount must be greater than zero and not exceed the remaining balance.')],
            ]);
        }

        return DB::transaction(function () use ($invoice, $data, $amount, $userId) {
            $userId = $userId ?? auth()->id();
            $invoice->loadMissing('supplier');

            $paymentRule = $this->postingRuleService->getRule($invoice->entity_id, PostingRuleService::RULE_SUPPLIER_PAYMENT);
            $paymentAccountId = !empty($data['payment_account_id'])
                ? (int) $data['payment_account_id']
                : $paymentRule?->credit_account_id;

            $journalEntryId = null;

            if (!$paymentRule || !$paymentRule->is_active || !$paymentRule->debit_account_id || !$paymentAccountId) {
                throw ValidationException::withMessages([
                    'posting_rule' => __('The supplier payment posting rule (or the paying cash/bank account) is not configured, so the payment cannot be posted.'),
                ]);
            }

            {
                $journal = $this->resolveJournal($invoice->entity_id, $paymentRule->journal_id, JournalType::CASH);

                if (!$journal) {
                    throw ValidationException::withMessages([
                        'posting_rule' => __('No active cash/bank journal was found for this entity, so the payment cannot be posted.'),
                    ]);
                }

                {
                    $narration = __('Supplier payment for :number — :supplier', [
                        'number' => $invoice->invoice_number,
                        'supplier' => $invoice->supplier?->name ?? '',
                    ]);
                    if (!empty(trim((string) ($data['notes'] ?? '')))) {
                        $narration .= ' | ' . trim((string) $data['notes']);
                    }

                    $entry = $this->journalEntryService->create([
                        'entity_id' => $invoice->entity_id,
                        'journal_id' => $journal->id,
                        'entry_date' => $data['payment_date'],
                        'accounting_date' => $data['payment_date'],
                        'reference' => $data['reference'] ?? ('PAY-' . $invoice->invoice_number),
                        'entry_type' => JournalEntryType::PAYMENT->value,
                        'narration' => $narration,
                        'post_immediately' => $paymentRule->auto_post,
                    ], [
                        [
                            'account_id' => $paymentRule->debit_account_id,
                            'cost_center_id' => $invoice->cost_center_id,
                            'partner_id' => $invoice->supplier_id,
                            'partner_type' => Supplier::class,
                            'partner_name' => $invoice->supplier?->name,
                            'description' => $narration,
                            'debit' => $amount,
                            'credit' => 0,
                            'line_order' => 1,
                        ],
                        [
                            'account_id' => $paymentAccountId,
                            'cost_center_id' => $invoice->cost_center_id,
                            'partner_id' => $invoice->supplier_id,
                            'partner_type' => Supplier::class,
                            'partner_name' => $invoice->supplier?->name,
                            'description' => $narration,
                            'debit' => 0,
                            'credit' => $amount,
                            'line_order' => 2,
                        ],
                    ], $userId);

                    $journalEntryId = $entry->id;
                }
            }

            $payment = $this->repository->createPayment([
                'purchase_invoice_id' => $invoice->id,
                'entity_id' => $invoice->entity_id,
                'supplier_id' => $invoice->supplier_id,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'payment_account_id' => $paymentAccountId,
                'journal_entry_id' => $journalEntryId,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            $newPaid = round((float) $invoice->paid_amount + $amount, 4);
            $newStatus = ($newPaid >= (float) $invoice->total_amount - 0.0001) ? 'paid' : 'partial';

            $this->repository->update($invoice, [
                'paid_amount' => $newPaid,
                'payment_status' => $newStatus,
                'updated_by' => $userId,
            ]);

            return $payment;
        });
    }

    /**
     * Default debit accounts known for the given items and warehouses.
     *
     * @param array<int, int|null> $itemIds
     * @param array<int, int|null> $warehouseIds
     * @return array{items: array<int, int>, categories: array<int, int>, itemCategory: array<int, int>, warehouses: array<int, int>}
     */
    public function defaultLineAccounts(array $itemIds = [], array $warehouseIds = []): array
    {
        $itemIds = array_values(array_filter(array_unique($itemIds)));
        $warehouseIds = array_values(array_filter(array_unique($warehouseIds)));

        $items = DB::table('items')->when($itemIds, fn ($q) => $q->whereIn('id', $itemIds))->get(['id', 'category_id', 'account_id']);

        return [
            'items'        => $items->whereNotNull('account_id')->pluck('account_id', 'id')->all(),
            'itemCategory' => $items->whereNotNull('category_id')->pluck('category_id', 'id')->all(),
            'categories'   => DB::table('item_categories')->whereNotNull('account_id')->pluck('account_id', 'id')->all(),
            'warehouses'   => DB::table('warehouses')->whereNotNull('account_id')
                ->when($warehouseIds, fn ($q) => $q->whereIn('id', $warehouseIds))->pluck('account_id', 'id')->all(),
        ];
    }

    /**
     * Pick the default debit account of one line: item → category → warehouse.
     * Returns null when nothing is configured, so the posting rule's account is used.
     *
     * @param array{items: array<int, int>, categories: array<int, int>, itemCategory: array<int, int>, warehouses: array<int, int>} $defaults
     */
    public function resolveLineAccount(?int $itemId, ?int $warehouseId, array $defaults): ?int
    {
        if ($itemId && isset($defaults['items'][$itemId])) {
            return (int) $defaults['items'][$itemId];
        }
        $categoryId = $itemId ? ($defaults['itemCategory'][$itemId] ?? null) : null;
        if ($categoryId && isset($defaults['categories'][$categoryId])) {
            return (int) $defaults['categories'][$categoryId];
        }
        if ($warehouseId && isset($defaults['warehouses'][$warehouseId])) {
            return (int) $defaults['warehouses'][$warehouseId];
        }

        return null;
    }

    protected function resolveJournal(int $entityId, ?int $preferredId, JournalType $fallbackType): ?Journal
    {
        if ($preferredId) {
            $preferred = Journal::where('id', $preferredId)->where('entity_id', $entityId)->where('is_active', true)->first();
            if ($preferred) {
                return $preferred;
            }
        }

        return Journal::where('entity_id', $entityId)
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN type = ? THEN 0 WHEN type = ? THEN 1 ELSE 2 END", [
                $fallbackType->value,
                JournalType::GENERAL->value,
            ])
            ->first();
    }
}
