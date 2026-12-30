<?php

namespace Modules\Inventory\Repositories\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Inventory\Models\StockDocument;

interface StockDocumentRepositoryInterface
{
    /** @param string[] $types */
    public function getDataTableQuery(array $types, array $filters = []): Builder;

    public function findWithDetails(int $id): ?StockDocument;

    public function lock(int $id): StockDocument;

    public function create(array $data): StockDocument;

    public function update(StockDocument $document, array $data): StockDocument;

    public function replaceLines(StockDocument $document, array $lines): void;

    /** @param array<int, array<string, mixed>> $values by line id */
    public function updateLines(StockDocument $document, array $values): void;

    public function delete(StockDocument $document): void;

    public function numberExists(int $entityId, string $number): bool;

    public function countOfType(int $entityId, string $type): int;
}
