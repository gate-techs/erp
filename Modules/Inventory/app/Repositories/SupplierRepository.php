<?php

namespace Modules\Inventory\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Repositories\Contracts\SupplierRepositoryInterface;

class SupplierRepository implements SupplierRepositoryInterface
{
    public function getDataTableQuery(array $filters = []): Builder
    {
        $query = Supplier::query()
            ->select('inventory_suppliers.*')
            ->withSum('purchaseInvoices as total_billed', 'total_amount')
            ->withSum('purchaseInvoices as total_paid', 'paid_amount');

        if (!empty($filters['entity_id'])) {
            $query->where('inventory_suppliers.entity_id', (int) $filters['entity_id']);
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $query->where('inventory_suppliers.is_active', (bool) $filters['is_active']);
        }

        return $query;
    }

    public function find(int $id): ?Supplier
    {
        return Supplier::find($id);
    }

    public function create(array $data): Supplier
    {
        return Supplier::create($data);
    }

    public function update(Supplier $supplier, array $data): Supplier
    {
        $supplier->update($data);

        return $supplier->fresh();
    }

    public function delete(Supplier $supplier): bool
    {
        return (bool) $supplier->delete();
    }

    public function codeExistsForEntity(int $entityId, string $code): bool
    {
        return Supplier::withTrashed()
            ->where('entity_id', $entityId)
            ->where('code', $code)
            ->exists();
    }

    public function countForEntityWithTrashed(int $entityId): int
    {
        return Supplier::withTrashed()->where('entity_id', $entityId)->count();
    }
}
