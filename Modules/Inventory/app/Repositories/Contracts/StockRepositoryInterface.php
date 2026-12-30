<?php

namespace Modules\Inventory\Repositories\Contracts;

use Illuminate\Support\Collection;
use Modules\Inventory\Models\Warehouse;

interface StockRepositoryInterface
{
    /** Active warehouses of the entity, and the given ones even when they are stopped. */
    public function warehouses(int $entityId, array $alwaysIncludeIds = []): Collection;

    /** @return array<int, string> names of all the warehouses by id */
    public function warehouseNames(): array;

    public function findWarehouse(int $entityId, int $warehouseId): ?Warehouse;

    /**
     * The items a warehouse can hold (no fixed assets), with what it has of each.
     *
     * @return Collection<int, object{id: int, code: string, name: string, unit: ?string, category_id: ?int, category: ?string, last_cost: float, quantity: float, cost_layers: array}>
     */
    public function itemsOfWarehouse(int $warehouseId): Collection;

    /** @return int[] ids of the given items that stock documents can use */
    public function stockItemIds(array $itemIds): array;

    /**
     * Stock on hand. Locked: rows that do not exist yet are created, and no other posting can change them.
     *
     * @return array<string, array{quantity: float, cost_layers: array}> by "item|warehouse"
     */
    public function stockOf(array $itemIds, array $warehouseIds, bool $lock = false): array;

    public function saveStock(int $itemId, int $warehouseId, float $quantity, array $costLayers): void;

    public function addMovements(array $rows): void;

    /**
     * Inventory account of each item that has one of its own, and of each warehouse.
     *
     * @return array{items: array<int, int>, warehouses: array<int, int>}
     */
    public function inventoryAccounts(int $entityId, array $itemIds, array $warehouseIds): array;

    /** @return array<int, int> item id => expense account of its category in this entity */
    public function expenseAccounts(int $entityId, array $itemIds): array;

    /** @return int[] ids of the given accounts that the entity can post to */
    public function postingAccountIds(int $entityId, array $accountIds): array;

    /** @return int[] ids of the given accounts that are asset accounts */
    public function assetAccountIds(array $accountIds): array;

    /** @return int[] items of the warehouse that already have a posted opening count */
    public function itemsWithOpening(int $warehouseId, array $itemIds): array;

    /** Balance of an account in the posted entries up to a date. */
    public function accountBalance(int $accountId, string $date): float;

    /** Rows of the item card up to a date: recorded movements of the stock, oldest first. */
    public function cardMovements(array $filters): Collection;

    /** Rows of the item card up to a date: purchases of the old books, which never changed the stock here. */
    public function cardOldPurchases(array $filters): Collection;

    /** @return array<int, float> recorded stock by item id */
    public function recordedStock(array $filters): array;
}
