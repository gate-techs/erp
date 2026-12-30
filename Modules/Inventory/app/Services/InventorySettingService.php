<?php

namespace Modules\Inventory\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\Models\IssueReason;
use Modules\Inventory\Repositories\Contracts\InventorySettingRepositoryInterface;

class InventorySettingService
{
    public function __construct(
        protected InventorySettingRepositoryInterface $repository
    ) {}

    //------------------------------------------
    /** Everything the settings screen shows. */
    public function screen(int $entityId): array
    {
        return [
            'settings' => $this->repository->forEntity($entityId),
            'warehouses' => $this->repository->warehouses($entityId),
            'categories' => $this->repository->categories(),
            'categoryAccounts' => $this->repository->categoryAccounts($entityId),
            'reasons' => $this->repository->reasons($entityId),
            'accounts' => $this->repository->accounts($entityId),
        ];
    }

    //------------------------------------------
    /** Accounts of the entity that entries can use. */
    public function accounts(int $entityId): Collection
    {
        return $this->repository->accounts($entityId);
    }

    //------------------------------------------
    /** @return array<int, string> "[code] name" by account id */
    public function accountNames(array $ids): array
    {
        return $this->repository->accountNames($ids);
    }

    //------------------------------------------
    public function selectableReasons(int $entityId, ?int $alwaysIncludeId = null): Collection
    {
        return $this->repository->selectableReasons($entityId, $alwaysIncludeId);
    }

    //------------------------------------------
    public function save(int $entityId, array $data, ?int $userId): void
    {
        DB::transaction(function () use ($entityId, $data, $userId) {
            $this->repository->save($entityId, ['cost_method' => $data['cost_method'], 'updated_by' => $userId]);
            $warehouses = [];
            foreach (['account_id' => 'warehouses', 'cost_center_id' => 'warehouse_centers'] as $column => $field) {
                foreach ($data[$field] ?? [] as $warehouseId => $id) {
                    $warehouses[$warehouseId][$column] = $id;
                }
            }
            $this->repository->saveWarehouses($entityId, $warehouses);
            $byCategory = [];
            foreach (['expense' => 'categories', 'income' => 'incomes', 'cost' => 'costs'] as $use => $field) {
                foreach ($data[$field] ?? [] as $categoryId => $accountId) {
                    $byCategory[$categoryId][$use] = $accountId;
                }
            }
            $this->repository->saveCategoryAccounts($entityId, $byCategory);
        });
    }

    //------------------------------------------
    public function saveReason(?IssueReason $reason, array $data): IssueReason
    {
        return $this->repository->saveReason($reason, $data);
    }

    //------------------------------------------
    public function deleteReason(IssueReason $reason): void
    {
        if ($this->repository->reasonIsUsed($reason)) {
            throw ValidationException::withMessages(['reason' => __('This reason is used in issues, so it cannot be deleted. Stop it instead.')]);
        }

        $this->repository->deleteReason($reason);
    }
}
