<?php

namespace Modules\Inventory\Services;

use Modules\Accounting\Exceptions\PostingRuleException;
use Modules\Accounting\Models\PostingRule;
use Modules\Accounting\Services\PostingRuleService;
use Modules\Inventory\Models\StockDocument;
use Modules\Inventory\Models\StockDocumentLine;
use Modules\Inventory\Repositories\Contracts\StockRepositoryInterface;
use Modules\Inventory\Support\CostLayers;

/**
 * What posting a stock document does: the stock after it, its movements and its journal entry.
 * Nothing is saved here, so the same calculation shows a draft and posts it.
 *
 * Every account comes from the document or from the settings:
 *   inventory   item, its category, the warehouse, then the posting rule
 *   expense     the line, the issue reason, the expense account of the item category, then the posting rule
 */
class StockPlanService
{
    private const NOTHING = 0.00005;

    private StockDocument $document;

    /** @var array<string, array{quantity: float, cost_layers: array}> */
    private array $stock;

    /** @var array<string, CostLayers> */
    private array $layers;

    /** @var array<string, float> debit less credit, by "account|cost center" */
    private array $balances;

    /** @var array<string, PostingRule> */
    private array $rules;

    private array $lines;
    private array $movements;
    private array $errors;
    private array $inventoryAccounts;
    private array $expenseAccounts;
    private string $method;
    private float $total;

    public function __construct(
        protected StockRepositoryInterface $repository,
        protected StockService $stockService,
        protected PostingRuleService $postingRules
    ) {}

    //------------------------------------------
    /**
     * @return array{layers: array<string, CostLayers>, movements: array, lines: array<int, array<string, float>>, entry: array<int, array{account_id: int, cost_center_id: ?int, debit: float, credit: float}>, rules: PostingRule[], total: float, errors: string[]}
     */
    public function of(StockDocument $document, bool $lock = false): array
    {
        $itemIds = $document->lines->pluck('item_id')->unique()->values()->all();
        $warehouseIds = array_values(array_filter([$document->warehouse_id, $document->to_warehouse_id]));

        $this->document = $document;
        $this->method = $this->stockService->costMethod($document->entity_id);
        $this->stock = $this->repository->stockOf($itemIds, $warehouseIds, $lock);
        $this->inventoryAccounts = $this->repository->inventoryAccounts($document->entity_id, $itemIds, $warehouseIds);
        $this->expenseAccounts = $this->repository->expenseAccounts($document->entity_id, $itemIds);
        $this->layers = $this->balances = $this->rules = $this->lines = $this->movements = $this->errors = [];
        $this->total = 0.0;

        try {
            $document->isCount() ? $this->count() : $this->move();
        } catch (PostingRuleException $e) {
            $this->errors[] = $e->getMessage();
        }

        return [
            'layers' => $this->layers,
            'movements' => $this->movements,
            'lines' => $this->lines,
            'entry' => $this->entry(),
            'rules' => array_values($this->rules),
            'total' => round($this->total, 4),
            'errors' => array_values(array_unique($this->errors)),
        ];
    }

    //------------------------------------------
    /** Issue, or transfer to another warehouse. */
    private function move(): void
    {
        $from = $this->document->warehouse;
        $to = $this->document->toWarehouse;
        $fromCenter = $from->cost_center_id;

        foreach ($this->document->lines as $line) {
            $quantity = (float) $line->quantity;
            $stock = $this->layersOf($line, $from->id);

            if ($quantity > $stock->quantity() + self::NOTHING) {
                $this->errors[] = __(':item: the stock of :warehouse is :available, and :quantity is needed.', [
                    'item' => $line->item->name,
                    'warehouse' => $from->name,
                    'available' => number_format($stock->quantity(), 3),
                    'quantity' => number_format($quantity, 3),
                ]);
                continue;
            }

            $amount = $stock->issue($quantity);
            $this->record($line, $from->id, $fromCenter, -$quantity, -$amount);
            $this->lines[$line->id] = ['unit_cost' => round($amount / $quantity, 4), 'amount' => $amount];
            $this->total += $amount;

            if ($this->document->type === StockDocument::TYPE_TRANSFER) {
                $toCenter = $to->cost_center_id;
                $this->layersOf($line, $to->id)->receive($quantity, $amount);
                $this->record($line, $to->id, $toCenter, $quantity, $amount);
                $this->post(PostingRuleService::RULE_STOCK_TRANSFER, 'debit', $this->inventoryAccount($line, $to->id), $toCenter ?? $fromCenter, $amount);
                $this->post(PostingRuleService::RULE_STOCK_TRANSFER, 'credit', $this->inventoryAccount($line, $from->id), $fromCenter ?? $toCenter, $amount);
                continue;
            }

            $costCenter = $this->document->cost_center_id ?? $fromCenter;
            $expense = $line->expense_account_id ?? $this->document->issueReason?->account_id ?? $this->expenseAccounts[$line->item_id] ?? null;
            $this->post(PostingRuleService::RULE_STOCK_ISSUE, 'debit', $expense, $costCenter, $amount);
            $this->post(PostingRuleService::RULE_STOCK_ISSUE, 'credit', $this->inventoryAccount($line, $from->id), $fromCenter ?? $costCenter, $amount);
        }
    }

    //------------------------------------------
    /** The stock becomes what was counted. */
    private function count(): void
    {
        $warehouse = $this->document->warehouse;
        $isOpening = $this->document->type === StockDocument::TYPE_OPENING;
        $opened = $isOpening ? $this->repository->itemsWithOpening($warehouse->id, $this->document->lines->pluck('item_id')->all()) : [];
        $uncounted = $this->document->lines->whereNull('counted_quantity')->count();

        if ($uncounted) {
            $this->errors[] = __(':count items have no counted quantity. Enter it, or remove them from the count.', ['count' => $uncounted]);
        }

        foreach ($this->document->lines->whereNotNull('counted_quantity') as $line) {
            $stock = $this->layersOf($line, $warehouse->id);
            $recorded = $stock->quantity();

            if (in_array($line->item_id, $opened, true)) {
                $this->errors[] = __(':item already has an opening count in :warehouse. Use a regular count.', ['item' => $line->item->name, 'warehouse' => $warehouse->name]);
                continue;
            }

            if (abs($recorded - (float) $line->system_quantity) > self::NOTHING) {
                $this->errors[] = __(':item: the recorded stock changed from :old to :new after the count was saved. Check it, then save the count again.', [
                    'item' => $line->item->name,
                    'old' => number_format((float) $line->system_quantity, 3),
                    'new' => number_format($recorded, 3),
                ]);
                continue;
            }

            $difference = round((float) $line->counted_quantity - $recorded, 4);
            $unitCost = (float) ($line->unit_cost ?? $stock->unitCost() ?? $line->item->cost_price);

            if ($difference < 0) {
                $amount = -$stock->issue(-$difference);
                $unitCost = round($amount / $difference, 4);
            } else {
                $amount = round($difference * $unitCost, 3);
            }

            if ($difference > 0) {
                $stock->receive($difference, $amount);
            }

            $this->lines[$line->id] = ['quantity' => $difference, 'unit_cost' => $unitCost, 'amount' => $amount];
            $this->total += $amount;

            // A line that changes nothing is still an opening: the item card starts from it
            if ($difference == 0 && !$isOpening) {
                continue;
            }

            $this->record($line, $warehouse->id, $warehouse->cost_center_id, $difference, $amount);

            if (!$this->document->makes_entry || $amount == 0) {
                continue;
            }

            $rule = match (true) {
                $isOpening => PostingRuleService::RULE_STOCK_OPENING,
                $amount < 0 => PostingRuleService::RULE_STOCK_SHORTAGE,
                default => PostingRuleService::RULE_STOCK_SURPLUS,
            };
            $inventory = $this->inventoryAccount($line, $warehouse->id);
            $costCenter = $this->document->cost_center_id ?? $warehouse->cost_center_id;

            if ($isOpening) {
                // The counterpart is the credit account of the rule in both directions
                $this->post($rule, 'debit', $inventory, $costCenter, $amount);
                $this->post($rule, 'credit', null, $costCenter, $amount);
            } else {
                $this->post($rule, 'debit', $amount < 0 ? null : $inventory, $costCenter, abs($amount));
                $this->post($rule, 'credit', $amount < 0 ? $inventory : null, $costCenter, abs($amount));
            }
        }
    }

    //------------------------------------------
    private function layersOf(StockDocumentLine $line, int $warehouseId): CostLayers
    {
        $key = "{$line->item_id}|{$warehouseId}";

        return $this->layers[$key] ??= $this->stockService->layers($this->stock[$key] ?? null, $this->method, (float) $line->item->cost_price);
    }

    //------------------------------------------
    private function inventoryAccount(StockDocumentLine $line, int $warehouseId): ?int
    {
        return $this->inventoryAccounts['items'][$line->item_id] ?? $this->inventoryAccounts['warehouses'][$warehouseId] ?? null;
    }

    //------------------------------------------
    private function record(StockDocumentLine $line, int $warehouseId, ?int $costCenterId, float $quantity, float $amount): void
    {
        $this->movements[] = [
            'entity_id' => $this->document->entity_id,
            'item_id' => $line->item_id,
            'warehouse_id' => $warehouseId,
            'cost_center_id' => $costCenterId,
            'movement_date' => $this->document->document_date->toDateString(),
            'quantity' => $quantity,
            'amount' => $amount,
            'stock_document_line_id' => $line->id,
        ];
    }

    //------------------------------------------
    /** One side of the entry. Without an account of its own it takes that of the posting rule. */
    private function post(string $ruleKey, string $side, ?int $accountId, ?int $costCenterId, float $amount): void
    {
        if ($amount == 0) {
            return;
        }

        $rule = $this->rules[$ruleKey] ??= $this->postingRules->requireRule($this->document->entity_id, $ruleKey, []);
        $accountId ??= $rule->{"{$side}_account_id"}
            // Refuses, and says which side of the rule is empty
            ?? $this->postingRules->requireRule($this->document->entity_id, $ruleKey, [$side])->{"{$side}_account_id"};
        $key = "$accountId|$costCenterId";
        $this->balances[$key] = round(($this->balances[$key] ?? 0) + ($side === 'debit' ? $amount : -$amount), 4);
    }

    //------------------------------------------
    /** Debits first. An account that is debited and credited alike has no line. */
    private function entry(): array
    {
        $lines = [];

        foreach (array_filter($this->balances) as $key => $balance) {
            [$accountId, $costCenterId] = explode('|', $key);
            $lines[] = [
                'account_id' => (int) $accountId,
                'cost_center_id' => $costCenterId === '' ? null : (int) $costCenterId,
                'debit' => max($balance, 0.0),
                'credit' => max(-$balance, 0.0),
            ];
        }

        usort($lines, fn (array $a, array $b) => $b['debit'] <=> $a['debit']);

        return $lines;
    }
}
