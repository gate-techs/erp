<?php

namespace Modules\Inventory\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Enums\JournalType;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Services\AssetCategoryService;
use Modules\Accounting\Services\FixedAssetService;
use Modules\Accounting\Services\JournalEntryService;
use Modules\Accounting\Services\PostingRuleService;
use Modules\Inventory\Models\PurchaseInvoice;
use Modules\Inventory\Models\PurchasePayment;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Repositories\Contracts\PurchaseInvoiceRepositoryInterface;

class PurchaseInvoiceService
{
    private const MAX_ASSETS_PER_LINE = 500;

    public function __construct(
        protected PurchaseInvoiceRepositoryInterface $repository,
        protected PostingRuleService $postingRuleService,
        protected JournalEntryService $journalEntryService,
        protected AssetCategoryService $assetCategories,
        protected FixedAssetService $fixedAssets,
        protected StockService $stock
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

    /** Saves the invoice and posts it in one step. */
    public function createInvoice(array $data, array $items, ?int $userId = null): PurchaseInvoice
    {
        return DB::transaction(fn () => $this->post($this->saveDraft(null, $data, $items, $userId), $userId));
    }

    /** Saves a new draft, or the changes of an existing one. Nothing reaches the books before post(). */
    public function saveDraft(?PurchaseInvoice $invoice, array $data, array $items, ?int $userId = null): PurchaseInvoice
    {
        if (empty($items)) {
            throw ValidationException::withMessages([
                'items' => [__('Please add at least one item to the purchase invoice.')],
            ]);
        }

        return DB::transaction(function () use ($invoice, $data, $items, $userId) {
            $invoice = $invoice ? $this->lockDraft($invoice) : null;
            $entityId = $invoice?->entity_id ?? (int) $data['entity_id'];
            $supplierId = !empty($data['supplier_id']) ? (int) $data['supplier_id'] : null;
            $userId = $userId ?? auth()->id();
            $paymentType = $data['payment_type'] ?? 'credit';
            if ($paymentType === 'credit' && !$supplierId) {
                throw ValidationException::withMessages([
                    'supplier_id' => [__('Supplier is required for credit purchase invoices.')],
                ]);
            }
            $defaultWarehouseId = !empty($data['warehouse_id']) ? (int) $data['warehouse_id'] : null;
            // Fixed assets go to the asset register, not to a warehouse
            $fixedAssetItemIds = $this->repository->fixedAssetItemIds(array_column($items, 'item_id'));

            $normalizedItems = [];
            $subtotal = 0.0;

            foreach ($items as $raw) {
                $isFixedAsset = in_array((int) ($raw['item_id'] ?? 0), $fixedAssetItemIds, true);
                $qty = round((float) ($raw['quantity'] ?? 0), 4);
                $price = round((float) ($raw['unit_price'] ?? 0), 4);
                if ($qty <= 0 || $price < 0) {
                    continue;
                }
                $lineTotal = round($qty * $price, 4);
                $subtotal = round($subtotal + $lineTotal, 4);

                $normalizedItems[] = [
                    'item_id' => !empty($raw['item_id']) ? (int) $raw['item_id'] : null,
                    'warehouse_id' => $isFixedAsset ? null : (!empty($raw['warehouse_id']) ? (int) $raw['warehouse_id'] : $defaultWarehouseId),
                    'expense_account_id' => !empty($raw['expense_account_id']) ? (int) $raw['expense_account_id'] : null,
                    'description' => $raw['description'] ?? null,
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'line_total' => $lineTotal,
                ];
            }

            // Lines the user left without an account get the default (item → category → warehouse).
            $defaults = $this->defaultLineAccounts($entityId, array_column($normalizedItems, 'item_id'), array_column($normalizedItems, 'warehouse_id'));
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

            $fields = [
                'supplier_id' => $supplierId,
                'warehouse_id' => $defaultWarehouseId,
                'cost_center_id' => !empty($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                'invoice_number' => ($data['invoice_number'] ?? null) ?: ($invoice?->invoice_number ?? $this->generateNextNumber($entityId)),
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'] ?? null,
                'payment_type' => $paymentType,
                // Empty: the posting rule decides
                'credit_account_id' => ($data['credit_account_id'] ?? null) ?: ($paymentType === 'cash' ? ($data['payment_account_id'] ?? null) : null),
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'total_amount' => $totalAmount,
                'notes' => $data['notes'] ?? null,
                'updated_by' => $userId,
            ];

            if ($invoice) {
                $invoice = $this->repository->update($invoice, $fields);
                $this->repository->deleteItems($invoice);
            } else {
                $invoice = $this->repository->create([
                    ...$fields,
                    'entity_id' => $entityId,
                    'status' => PurchaseInvoice::STATUS_DRAFT,
                    'paid_amount' => 0,
                    'payment_status' => 'unpaid',
                    'created_by' => $userId,
                ]);
            }

            $this->repository->createItems($invoice, $normalizedItems);

            return $invoice;
        });
    }

    public function deleteDraft(PurchaseInvoice $invoice): void
    {
        DB::transaction(fn () => $this->repository->delete($this->lockDraft($invoice)));
    }

    /** Posts a draft: its journal entry, the stock of its items and the assets of its fixed asset items. */
    public function post(PurchaseInvoice $invoice, ?int $userId = null): PurchaseInvoice
    {
        return DB::transaction(function () use ($invoice, $userId) {
            $this->lockDraft($invoice);
            $invoice = $this->findWithDetails($invoice->id);

            $userId = $userId ?? auth()->id();
            $entityId = $invoice->entity_id;
            $supplier = $invoice->supplier;
            $supplierName = $supplier?->name ?? __('Cash Supplier');
            $partnerType = $supplier ? Supplier::class : null;
            $isCash = $invoice->payment_type === 'cash';
            $subtotal = (float) $invoice->subtotal;
            $discount = (float) $invoice->discount_amount;
            $totalAmount = (float) $invoice->total_amount;
            $lines = $invoice->items;

            // 1. The posting rule: without it nothing is posted
            $ruleKey = $isCash
                ? PostingRuleService::RULE_PURCHASE_CASH
                : PostingRuleService::RULE_PURCHASE_CREDIT;

            $mainRule = $this->postingRuleService->getRule($entityId, $ruleKey);
            $discountRule = $discount > 0
                ? $this->postingRuleService->getRule($entityId, PostingRuleService::RULE_PURCHASE_DISCOUNT)
                : null;

            if (!$mainRule || !$mainRule->is_active || !$mainRule->debit_account_id || !$mainRule->credit_account_id) {
                // Never post a purchase invoice that moves stock but leaves the books untouched.
                throw ValidationException::withMessages([
                    'posting_rule' => __('The purchase posting rule is not configured or inactive. Set the inventory and supplier/cash accounts in Accounting Routing Settings before posting invoices.'),
                ]);
            }

            if ($discount > 0 && (!$discountRule || !$discountRule->is_active || !$discountRule->debit_account_id || !$discountRule->credit_account_id)) {
                throw ValidationException::withMessages([
                    'posting_rule' => __('This invoice has a discount but the purchase discount posting rule is not configured or inactive.'),
                ]);
            }

            // 2. The stock of the items, with its cost
            $stockLines = $lines->filter(fn ($line) => $line->item_id && $line->warehouse_id && !$line->item?->is_fixed_asset);
            $this->stock->receivePurchase($entityId, $invoice->invoice_date->toDateString(), $stockLines->map(fn ($line) => [
                'line_id' => $line->id,
                'item_id' => $line->item_id,
                'warehouse_id' => $line->warehouse_id,
                'cost_center_id' => $line->warehouse?->cost_center_id ?? $invoice->cost_center_id,
                'account_id' => $line->expense_account_id ?: $mainRule->debit_account_id,
                'quantity' => (float) $line->quantity,
                'amount' => (float) $line->line_total,
            ])->values()->all());
            foreach ($stockLines->where('unit_price', '>', 0) as $line) {
                $this->repository->updateItemCost($line->item_id, (float) $line->unit_price);
            }

            // 3. The journal entry
            {
                $journal = $this->resolveJournal($entityId, $mainRule->journal_id, JournalType::PURCHASE);

                if (!$journal) {
                    throw ValidationException::withMessages([
                        'posting_rule' => __('No active purchase journal was found for this entity, so the invoice cannot be posted.'),
                    ]);
                }

                {
                    // Credit side: the account chosen on the invoice, else the posting rule.
                    $creditAccountId = $invoice->credit_account_id ?: $mainRule->credit_account_id;

                    $narration = __('Purchase Invoice :number — :supplier', [
                        'number' => $invoice->invoice_number,
                        'supplier' => $supplierName,
                    ]);
                    if (!empty(trim((string) ($invoice->notes ?? '')))) {
                        $narration .= ' | ' . trim((string) $invoice->notes);
                    }

                    // Group debit amounts by account (inventory default vs direct expense lines)
                    $debitBuckets = [];
                    foreach ($lines as $line) {
                        $debitAccId = $line->expense_account_id ?: $mainRule->debit_account_id;
                        $debitBuckets[$debitAccId] = round(($debitBuckets[$debitAccId] ?? 0) + (float) $line->line_total, 4);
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

                    $updateData = [
                        'status' => PurchaseInvoice::STATUS_POSTED,
                        'journal_entry_id' => $mainEntry->id,
                        'paid_amount' => $isCash ? $totalAmount : 0,
                        'payment_status' => $isCash ? 'paid' : 'unpaid',
                        'updated_by' => $userId,
                    ];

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

                    $this->repository->update($invoice, $updateData);

                    // 4. Assets of the fixed asset items, as drafts for the accountant to review
                    $this->createAssets($invoice, $mainEntry->id, (int) $mainRule->debit_account_id, $userId);
                }
            }

            return $this->findWithDetails($invoice->id);
        });
    }

    private function lockDraft(PurchaseInvoice $invoice): PurchaseInvoice
    {
        $invoice = $this->repository->lock($invoice->id);

        if (!$invoice->isDraft()) {
            throw ValidationException::withMessages([
                'status' => [__('This invoice is already posted, so it cannot be changed.')],
            ]);
        }

        return $invoice;
    }

    /** One asset for each unit of the line, or one for the whole line when the item is a grouped asset. */
    private function createAssets(PurchaseInvoice $invoice, int $entryId, int $defaultDebitAccountId, ?int $userId): void
    {
        $categoryAccounts = $this->assetCategories->accountsOf($invoice->entity_id);

        foreach ($invoice->items as $line) {
            $item = $line->item;
            if (!$item?->is_fixed_asset || !$item->auto_create_asset) {
                continue;
            }

            $name = $item->translate('ar')?->name ?? $item->translate('en')?->name ?? $item->code;
            $accounts = $categoryAccounts->get($item->asset_category_id);
            $quantity = (float) $line->quantity;
            $count = $item->is_grouped_asset ? 1 : (int) $quantity;

            $error = match (true) {
                !$item->asset_category_id => __('The item :item has no asset category.', ['item' => $name]),
                !$accounts => __('The asset category :category has no accounts in this entity.', ['category' => $item->assetCategory?->name]),
                !$item->is_grouped_asset && $quantity !== (float) $count => __('The quantity of :item must be a whole number: each unit becomes an asset.', ['item' => $name]),
                $count > self::MAX_ASSETS_PER_LINE => __('The line of :item would create more than :max assets. Make the item a grouped asset or split the line.', ['item' => $name, 'max' => self::MAX_ASSETS_PER_LINE]),
                default => null,
            };
            if ($error) {
                throw ValidationException::withMessages(['items' => [$error]]);
            }

            $this->fixedAssets->createPurchasedDrafts([
                'entity_id' => $invoice->entity_id,
                'name' => Str::limit($name, 188),
                'asset_category_id' => $item->asset_category_id,
                'quantity' => $item->is_grouped_asset ? $quantity : 1,
                'cost_center_id' => $invoice->cost_center_id,
                // The account the entry really debited, so the register always agrees with the ledger
                'asset_account_id' => $line->expense_account_id ?: $defaultDebitAccountId,
                'accumulated_depreciation_account_id' => $accounts->accumulated_depreciation_account_id,
                'depreciation_expense_account_id' => $accounts->depreciation_expense_account_id,
                'journal_id' => $accounts->journal_id,
                'acquisition_journal_entry_id' => $entryId,
                'purchase_invoice_item_id' => $line->id,
                'purchase_date' => $invoice->invoice_date->toDateString(),
                'depreciation_start_date' => $invoice->invoice_date->toDateString(),
                'purchase_cost' => (float) $line->line_total,
                'useful_life_months' => $accounts->category->useful_life_months,
                'created_by' => $userId,
                'updated_by' => $userId,
            ], $count);
        }
    }

    public function registerPayment(PurchaseInvoice $invoice, array $data, ?int $userId = null): PurchasePayment
    {
        if ($invoice->isDraft()) {
            throw ValidationException::withMessages([
                'amount' => [__('Post the invoice before you register a payment.')],
            ]);
        }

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

            return $this->savePayment($invoice, [
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'payment_account_id' => $paymentAccountId,
                'journal_entry_id' => $journalEntryId,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ], $userId);
        });
    }

    /**
     * A payment voucher paid this invoice. Its entry is already posted, so none is made here.
     *
     * @param array{payment_date: string, amount: float, payment_account_id: int, journal_entry_id: int, reference: ?string} $payment
     */
    public function recordVoucherPayment(int $entityId, int $supplierId, string $number, array $payment, ?int $userId): PurchasePayment
    {
        return DB::transaction(function () use ($entityId, $supplierId, $number, $payment, $userId) {
            $invoice = $this->repository->lockByNumber($entityId, $supplierId, $number);

            if (!$invoice || $payment['amount'] > $invoice->remaining_amount + 0.0001) {
                throw ValidationException::withMessages([
                    'lines' => [__('The amount for :document is more than what is left of it.', ['document' => $number])],
                ]);
            }

            return $this->savePayment($invoice, $payment, $userId);
        });
    }

    /** The entry of these payments was reversed, so the invoices are due again. */
    public function removePaymentsOfEntry(int $journalEntryId): void
    {
        DB::transaction(function () use ($journalEntryId) {
            foreach ($this->repository->paymentsOfEntry($journalEntryId) as $payment) {
                $invoice = $this->repository->lock($payment->purchase_invoice_id);
                $this->repository->deletePayment($payment);
                $this->setPaid($invoice, (float) $invoice->paid_amount - (float) $payment->amount);
            }
        });
    }

    private function savePayment(PurchaseInvoice $invoice, array $payment, ?int $userId): PurchasePayment
    {
        $saved = $this->repository->createPayment([
            ...$payment,
            'purchase_invoice_id' => $invoice->id,
            'entity_id' => $invoice->entity_id,
            'supplier_id' => $invoice->supplier_id,
            'created_by' => $userId,
        ]);
        $this->setPaid($invoice, (float) $invoice->paid_amount + $payment['amount'], $userId);

        return $saved;
    }

    private function setPaid(PurchaseInvoice $invoice, float $paid, ?int $userId = null): void
    {
        $paid = round(max(0, $paid), 4);

        $this->repository->update($invoice, [
            'paid_amount' => $paid,
            'payment_status' => match (true) {
                $paid >= (float) $invoice->total_amount - 0.0001 => 'paid',
                $paid > 0 => 'partial',
                default => 'unpaid',
            },
            'updated_by' => $userId ?? auth()->id(),
        ]);
    }

    /**
     * Default debit accounts known for the given items and warehouses.
     * Items and categories are shared by the entities: an account of another entity is not a default here.
     *
     * @param array<int, int|null> $itemIds
     * @param array<int, int|null> $warehouseIds
     * @return array{assets: array<int, int>, items: array<int, int>, categories: array<int, int>, itemCategory: array<int, int>, warehouses: array<int, int>}
     */
    public function defaultLineAccounts(int $entityId, array $itemIds = [], array $warehouseIds = []): array
    {
        $itemIds = array_values(array_filter(array_unique($itemIds)));
        $warehouseIds = array_values(array_filter(array_unique($warehouseIds)));

        $ownAccounts = DB::table('accounts')->where('entity_id', $entityId)->select('id');
        $items = DB::table('items')->when($itemIds, fn ($q) => $q->whereIn('id', $itemIds))->get(['id', 'category_id', 'account_id']);

        return [
            // A fixed asset is debited to the account of its category
            'assets'       => $this->assetAccountsOfItems($entityId, $itemIds),
            'items'        => $items->whereIn('account_id', (clone $ownAccounts)->whereIn('id', $items->pluck('account_id')->filter()->unique())->pluck('id'))->pluck('account_id', 'id')->all(),
            'itemCategory' => $items->whereNotNull('category_id')->pluck('category_id', 'id')->all(),
            'categories'   => DB::table('item_categories')->whereIn('account_id', $ownAccounts)->pluck('account_id', 'id')->all(),
            'warehouses'   => DB::table('warehouses')->whereIn('account_id', $ownAccounts)
                ->when($warehouseIds, fn ($q) => $q->whereIn('id', $warehouseIds))->pluck('account_id', 'id')->all(),
        ];
    }

    /** @return array<int, int> item id => the asset account of its category in this entity */
    private function assetAccountsOfItems(int $entityId, array $itemIds): array
    {
        $accounts = $this->assetCategories->accountsOf($entityId);

        return array_filter(array_map(
            fn (int $categoryId) => $accounts->get($categoryId)?->asset_account_id,
            $this->repository->assetCategoriesOfItems($itemIds)
        ));
    }

    /**
     * Pick the default debit account of one line: asset category → item → category → warehouse.
     * Returns null when nothing is configured, so the posting rule's account is used.
     *
     * @param array{assets: array<int, int>, items: array<int, int>, categories: array<int, int>, itemCategory: array<int, int>, warehouses: array<int, int>} $defaults
     */
    public function resolveLineAccount(?int $itemId, ?int $warehouseId, array $defaults): ?int
    {
        if ($itemId && isset($defaults['assets'][$itemId])) {
            return (int) $defaults['assets'][$itemId];
        }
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
