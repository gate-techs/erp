<?php

namespace Modules\Inventory\Repositories\Contracts;

use Illuminate\Support\Collection;
use Modules\Inventory\Models\InventorySetting;
use Modules\Inventory\Models\IssueReason;

interface InventorySettingRepositoryInterface
{
    /** The saved settings, or new ones with the defaults. */
    public function forEntity(int $entityId): InventorySetting;

    public function save(int $entityId, array $data): InventorySetting;

    public function warehouses(int $entityId): Collection;

    /** @param array<int, ?int> $accounts warehouse id => account id */
    public function saveWarehouses(int $entityId, array $rows): void;

    public function categories(): Collection;

    /** @return array<int, array{expense: ?int, income: ?int, cost: ?int}> by category id */
    public function categoryAccounts(int $entityId): array;

    /** @param array<int, array{expense?: ?int, income?: ?int, cost?: ?int}> $accounts by category id */
    public function saveCategoryAccounts(int $entityId, array $accounts): void;

    public function accounts(int $entityId): Collection;

    /** @return array<int, string> "[code] name" by account id */
    public function accountNames(array $ids): array;

    public function reasons(int $entityId): Collection;

    /** Active reasons, and the given one even when it is stopped. */
    public function selectableReasons(int $entityId, ?int $alwaysIncludeId = null): Collection;

    public function saveReason(?IssueReason $reason, array $data): IssueReason;

    public function reasonIsUsed(IssueReason $reason): bool;

    public function deleteReason(IssueReason $reason): void;
}
