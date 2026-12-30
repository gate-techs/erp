<?php

namespace Modules\Inventory\Services;

use Illuminate\Support\Collection;
use Modules\Inventory\Repositories\Contracts\InventorySettingRepositoryInterface;
use Modules\Inventory\Repositories\Contracts\StockRepositoryInterface;
use Modules\Inventory\Support\CostLayers;

/** What each warehouse has of each item, and what it cost. */
class StockService
{
    private const NOTHING = 0.00005;

    public function __construct(
        protected StockRepositoryInterface $stock,
        protected InventorySettingRepositoryInterface $settings
    ) {}

    //------------------------------------------
    public function warehouses(int $entityId, array $alwaysIncludeIds = []): Collection
    {
        return $this->stock->warehouses($entityId, $alwaysIncludeIds);
    }

    //------------------------------------------
    public function costMethod(int $entityId): string
    {
        return $this->settings->forEntity($entityId)->cost_method;
    }

    //------------------------------------------
    /**
     * @param array{quantity: float, cost_layers: array}|null $stock
     * @param float $unitCost for a stock whose cost was never recorded
     */
    public function layers(?array $stock, string $method, float $unitCost = 0): CostLayers
    {
        $layers = new CostLayers($stock['cost_layers'] ?? [], $method);
        $quantity = (float) ($stock['quantity'] ?? 0);

        return abs($quantity - $layers->quantity()) <= self::NOTHING
            ? $layers
            : new CostLayers($quantity > 0 ? [[$quantity, round($quantity * ($layers->unitCost() ?? $unitCost), 4)]] : [], $method);
    }

    //------------------------------------------
    /**
     * Adds the lines of a posted purchase invoice to the stock. Runs inside the transaction of the invoice.
     *
     * @param array<int, array{line_id: int, item_id: int, warehouse_id: int, cost_center_id: ?int, account_id: int, quantity: float, amount: float}> $lines
     */
    public function receivePurchase(int $entityId, string $date, array $lines): void
    {
        if (!$lines) {
            return;
        }

        $method = $this->costMethod($entityId);
        $assetAccounts = $this->stock->assetAccountIds(array_unique(array_column($lines, 'account_id')));
        $stock = $this->stock->stockOf(array_column($lines, 'item_id'), array_values(array_unique(array_column($lines, 'warehouse_id'))), true);
        $layers = [];
        $movements = [];

        foreach ($lines as $line) {
            $key = "{$line['item_id']}|{$line['warehouse_id']}";
            $layers[$key] ??= $this->layers($stock[$key] ?? null, $method);
            // Bought straight on an expense account: its cost is already spent, so it has no value in the stock
            $amount = in_array($line['account_id'], $assetAccounts, true) ? $line['amount'] : 0.0;
            $layers[$key]->receive($line['quantity'], $amount);
            $movements[] = [
                'entity_id' => $entityId,
                'item_id' => $line['item_id'],
                'warehouse_id' => $line['warehouse_id'],
                'cost_center_id' => $line['cost_center_id'],
                'movement_date' => $date,
                'quantity' => $line['quantity'],
                'amount' => $amount,
                'purchase_invoice_item_id' => $line['line_id'],
            ];
        }

        $this->save($layers);
        $this->stock->addMovements($movements);
    }

    //------------------------------------------
    /** @param array<string, CostLayers> $layers by "item|warehouse" */
    public function save(array $layers): void
    {
        foreach ($layers as $key => $stock) {
            [$itemId, $warehouseId] = array_map('intval', explode('|', $key));
            $this->stock->saveStock($itemId, $warehouseId, $stock->quantity(), $stock->toArray());
        }
    }

    //------------------------------------------
    /**
     * The items of the form of a stock document.
     *
     * @return array<int, array{id: int, code: string, name: string, unit: ?string, category_id: ?int, category: ?string, selling_price: float, quantity: float, cost: float}>
     */
    public function itemsOfWarehouse(int $entityId, int $warehouseId): array
    {
        abort_unless($this->stock->warehouses($entityId, [$warehouseId])->contains('id', $warehouseId), 404);
        $method = $this->costMethod($entityId);

        return $this->stock->itemsOfWarehouse($warehouseId)
            ->map(fn (object $item) => [
                'id' => $item->id,
                'code' => $item->code,
                'name' => $item->name,
                'unit' => $item->unit,
                'category_id' => $item->category_id,
                'category' => $item->category,
                'selling_price' => $item->selling_price,
                'quantity' => $item->quantity,
                'cost' => $this->layers((array) $item, $method, $item->last_cost)->unitCost() ?? $item->last_cost,
            ])
            ->values()
            ->all();
    }
}
