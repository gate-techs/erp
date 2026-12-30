<?php

namespace Modules\Accounting\Repositories\Contracts;

use Illuminate\Support\Collection;
use Modules\Accounting\Models\AssetCategory;

interface AssetCategoryRepositoryInterface
{
    /** Every category with the accounts the user can see. */
    public function all(): Collection;

    public function find(int $id): ?AssetCategory;

    /** @param array<int, array<string, int|null>> $accounts of each entity id; an empty array removes its accounts */
    public function save(?AssetCategory $category, array $data, array $accounts): AssetCategory;

    public function isUsed(AssetCategory $category): bool;

    public function delete(AssetCategory $category): void;

    /** The accounts of every category in one entity, by category id. */
    public function accountsOf(int $entityId): Collection;

    /** Entities with their posting accounts and journals, for the form. */
    public function formEntities(): Collection;

    /** The accounts and the life the registered assets use most, for each entity and asset account. */
    public function registeredGroups(): Collection;

    /** The category that already uses an asset account of this code in any entity. */
    public function findByAssetAccountCode(string $code): ?AssetCategory;

    /** Gives an entity without accounts for a category its own accounts of the same codes, when it has all of them. */
    public function copyAccountsByCode(): void;

    /** Gives the category to the assets and items of these accounts that have none. */
    public function linkAssetsAndItems(): void;
}
