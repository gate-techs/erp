<?php

namespace Modules\Inventory\Services;

use Modules\Accounting\Exceptions\PostingRuleException;
use Modules\Accounting\Models\PostingRule;
use Modules\Accounting\Services\PostingRuleService;
use Modules\Accounting\Support\LedgerParty;
use Modules\Inventory\Models\SalesInvoice;
use Modules\Inventory\Models\SalesInvoiceItem;
use Modules\Inventory\Repositories\Contracts\SalesInvoiceRepositoryInterface;
use Modules\Inventory\Repositories\Contracts\StockRepositoryInterface;
use Modules\Inventory\Support\CostLayers;

/**
 * What posting a sales invoice does: the stock after it, its movements and its journal entry.
 * Nothing is saved here, so the same calculation shows a draft and posts it.
 *
 *   customer    the posting rule of the sales invoice (debit)
 *   income      the line, else the item category, else the posting rule (credit)
 *   cost        the item category, else the posting rule of the cost (debit)
 *   inventory   the item, its category, the warehouse, else the posting rule of the cost (credit)
 */
class SalesInvoicePlanService
{
    private const NOTHING = 0.00005;

    public function __construct(
        protected SalesInvoiceRepositoryInterface $invoices,
        protected StockRepositoryInterface $stock,
        protected StockService $stockService,
        protected PostingRuleService $rules
    ) {}

    //------------------------------------------
    /**
     * @return array{layers: array<string, CostLayers>, movements: array, costs: array<int, float>, cost: float, entry: array<int, array>, rule: ?PostingRule, errors: string[]}
     */
    public function of(SalesInvoice $invoice, bool $lock = false): array
    {
        $plan = ['layers' => [], 'movements' => [], 'costs' => [], 'cost' => 0.0, 'entry' => [], 'rule' => null, 'errors' => []];

        try {
            $plan['rule'] = $this->rules->requireRule($invoice->entity_id, PostingRuleService::RULE_SALES_INVOICE, ['debit']);
            $income = $this->income($invoice, $plan['rule']);
            $costs = $this->issue($invoice, $plan, $lock);
            $plan['entry'] = $this->entry($invoice, $plan['rule'], $income, $costs);
        } catch (PostingRuleException $e) {
            $plan['errors'][] = $e->getMessage();
        }

        $plan['cost'] = round(array_sum($plan['costs']), 4);
        $plan['errors'] = array_values(array_unique($plan['errors']));

        return $plan;
    }

    //------------------------------------------
    /** @return array<int, float> income by account */
    private function income(SalesInvoice $invoice, PostingRule $rule): array
    {
        $income = [];
        $itemIds = $invoice->lines->pluck('item_id')->filter()->unique()->values()->all();
        $ofCategory = $itemIds ? $this->invoices->categoryAccounts($invoice->entity_id, $itemIds)['income'] : [];

        foreach ($invoice->lines as $line) {
            $accountId = $line->income_account_id
                ?? $ofCategory[$line->item_id]
                ?? $rule->credit_account_id
                ?? $this->rules->requireRule($invoice->entity_id, PostingRuleService::RULE_SALES_INVOICE)->credit_account_id;
            $income[$accountId] = round(($income[$accountId] ?? 0) + (float) $line->line_total, 4);
        }

        return $income;
    }

    //------------------------------------------
    /**
     * Takes the items out of the warehouse.
     *
     * @return array<string, float> debit less credit of the cost and of the inventory, by account
     */
    private function issue(SalesInvoice $invoice, array &$plan, bool $lock): array
    {
        $lines = $invoice->lines->whereNotNull('item_id');
        if ($lines->isEmpty()) {
            return [];
        }

        $entityId = $invoice->entity_id;
        $warehouse = $invoice->warehouse;
        $itemIds = $lines->pluck('item_id')->unique()->values()->all();
        $method = $this->stockService->costMethod($entityId);
        $stock = $this->stock->stockOf($itemIds, [$warehouse->id], $lock);
        $inventory = $this->stock->inventoryAccounts($entityId, $itemIds, [$warehouse->id]);
        $costAccounts = $this->invoices->categoryAccounts($entityId, $itemIds)['cost'];
        $balances = [];

        foreach ($lines as $line) {
            $key = "{$line->item_id}|{$warehouse->id}";
            $layers = $plan['layers'][$key] ??= $this->stockService->layers($stock[$key] ?? null, $method, (float) $line->item->cost_price);
            $quantity = (float) $line->quantity;

            if ($quantity > $layers->quantity() + self::NOTHING) {
                $plan['errors'][] = __(':item: the stock of :warehouse is :available, and :quantity is needed.', [
                    'item' => $line->item->name,
                    'warehouse' => $warehouse->name,
                    'available' => number_format($layers->quantity(), 3),
                    'quantity' => number_format($quantity, 3),
                ]);
                continue;
            }

            $amount = $layers->issue($quantity);
            $plan['costs'][$line->id] = $amount;
            $plan['movements'][] = $this->movement($invoice, $line, -$quantity, -$amount);

            if ($amount == 0) {
                continue;
            }
            $debit = $costAccounts[$line->item_id] ?? $this->costRule($entityId, 'debit')->debit_account_id;
            $credit = $inventory['items'][$line->item_id] ?? $inventory['warehouses'][$warehouse->id] ?? $this->costRule($entityId, 'credit')->credit_account_id;
            $balances[$debit] = round(($balances[$debit] ?? 0) + $amount, 4);
            $balances[$credit] = round(($balances[$credit] ?? 0) - $amount, 4);
        }

        return $balances;
    }

    //------------------------------------------
    private function movement(SalesInvoice $invoice, SalesInvoiceItem $line, float $quantity, float $amount): array
    {
        return [
            'entity_id' => $invoice->entity_id,
            'item_id' => $line->item_id,
            'warehouse_id' => $invoice->warehouse_id,
            'cost_center_id' => $invoice->warehouse->cost_center_id ?? $invoice->cost_center_id,
            'movement_date' => $invoice->invoice_date->toDateString(),
            'quantity' => $quantity,
            'amount' => $amount,
            'sales_invoice_item_id' => $line->id,
        ];
    }

    //------------------------------------------
    private function costRule(int $entityId, string $side): PostingRule
    {
        return $this->rules->requireRule($entityId, PostingRuleService::RULE_SALES_INVOICE_COST, [$side]);
    }

    //------------------------------------------
    /** One entry, as the old books have it: the customer, the income, then the cost of what was sold. */
    private function entry(SalesInvoice $invoice, PostingRule $rule, array $income, array $costs): array
    {
        $line = fn (int $accountId, float $balance) => [
            'account_id' => $accountId,
            'debit' => max($balance, 0.0),
            'credit' => max(-$balance, 0.0),
        ];
        $entry = [[
            ...$line($rule->debit_account_id, (float) $invoice->total_amount),
            'partner_type' => LedgerParty::PARTNER_TYPES[LedgerParty::CUSTOMER],
            'partner_name' => $invoice->customer_name,
        ]];

        foreach (array_filter($income) as $accountId => $amount) {
            $entry[] = $line($accountId, -$amount);
        }
        arsort($costs);
        foreach (array_filter($costs) as $accountId => $balance) {
            $entry[] = $line($accountId, $balance);
        }

        return array_map(fn (array $row) => $row + [
            'cost_center_id' => $invoice->cost_center_id ?? $invoice->warehouse?->cost_center_id,
        ], $entry);
    }
}
