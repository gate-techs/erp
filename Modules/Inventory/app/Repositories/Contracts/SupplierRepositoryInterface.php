<?php

namespace Modules\Inventory\Repositories\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Inventory\Models\Supplier;

interface SupplierRepositoryInterface
{
    public function getDataTableQuery(array $filters = []): Builder;

    public function find(int $id): ?Supplier;

    public function create(array $data): Supplier;

    public function update(Supplier $supplier, array $data): Supplier;

    public function delete(Supplier $supplier): bool;

    public function codeExistsForEntity(int $entityId, string $code): bool;

    public function countForEntityWithTrashed(int $entityId): int;
}
