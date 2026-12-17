<?php

namespace Modules\Inventory\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Repositories\Contracts\SupplierRepositoryInterface;

class SupplierService
{
    public function __construct(
        protected SupplierRepositoryInterface $repository
    ) {}

    public function getDataTableQuery(array $filters = []): Builder
    {
        return $this->repository->getDataTableQuery($filters);
    }

    public function generateNextCode(int $entityId): string
    {
        $count = $this->repository->countForEntityWithTrashed($entityId) + 1;
        do {
            $code = 'SUP-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $exists = $this->repository->codeExistsForEntity($entityId, $code);
            $count++;
        } while ($exists);

        return $code;
    }

    public function create(array $data, ?int $userId = null): Supplier
    {
        $entityId = (int) $data['entity_id'];
        $userId = $userId ?? auth()->id();

        $data['code'] = !empty($data['code']) ? $data['code'] : $this->generateNextCode($entityId);
        $data['is_active'] = $data['is_active'] ?? true;
        $data['created_by'] = $userId;
        $data['updated_by'] = $userId;

        return $this->repository->create($data);
    }

    public function update(Supplier $supplier, array $data, ?int $userId = null): Supplier
    {
        $data['updated_by'] = $userId ?? auth()->id();

        return $this->repository->update($supplier, $data);
    }

    public function delete(Supplier $supplier): bool
    {
        if ($supplier->purchaseInvoices()->exists()) {
            throw ValidationException::withMessages([
                'delete' => [__('Cannot delete a supplier who has purchase invoices.')],
            ]);
        }

        return $this->repository->delete($supplier);
    }
}
