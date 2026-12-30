<?php

namespace Modules\Inventory\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\Inventory\Models\StockDocument;
use Modules\Inventory\Models\StockDocumentLine;
use Modules\Inventory\Repositories\Contracts\StockDocumentRepositoryInterface;

class StockDocumentRepository implements StockDocumentRepositoryInterface
{
    private const CHUNK = 500;

    //------------------------------------------
    public function getDataTableQuery(array $types, array $filters = []): Builder
    {
        $filter = fn (string $name) => $filters[$name] ?? null ?: null;

        return StockDocument::query()
            ->select('inventory_stock_documents.*')
            ->with(['warehouse.translations', 'toWarehouse.translations', 'costCenter.translations', 'issueReason', 'creator'])
            ->withCount('lines')
            ->whereIn('type', $types)
            ->when($filter('entity_id'), fn ($q, $id) => $q->where('entity_id', (int) $id))
            ->when($filter('type'), fn ($q, $type) => $q->where('type', $type))
            ->when($filter('status'), fn ($q, $status) => $q->where('status', $status))
            // A transfer belongs to the warehouse it leaves and to the one it enters
            ->when($filter('warehouse_id'), fn ($q, $id) => $q->where(fn ($either) => $either->where('warehouse_id', (int) $id)->orWhere('to_warehouse_id', (int) $id)))
            ->when($filter('from_date'), fn ($q, $date) => $q->whereDate('document_date', '>=', $date))
            ->when($filter('to_date'), fn ($q, $date) => $q->whereDate('document_date', '<=', $date));
    }

    //------------------------------------------
    public function findWithDetails(int $id): ?StockDocument
    {
        return StockDocument::with([
            'entity.translations', 'warehouse.translations', 'toWarehouse.translations',
            'costCenter.translations', 'issueReason', 'journalEntry', 'creator', 'poster',
            'lines.item.translations', 'lines.item.unit.translations', 'lines.expenseAccount.translations',
        ])->find($id);
    }

    //------------------------------------------
    public function lock(int $id): StockDocument
    {
        return StockDocument::lockForUpdate()->findOrFail($id);
    }

    //------------------------------------------
    public function create(array $data): StockDocument
    {
        return StockDocument::create($data);
    }

    //------------------------------------------
    public function update(StockDocument $document, array $data): StockDocument
    {
        $document->update($data);

        return $document;
    }

    //------------------------------------------
    public function replaceLines(StockDocument $document, array $lines): void
    {
        $document->lines()->delete();
        $now = now();

        foreach (array_chunk($lines, self::CHUNK) as $chunk) {
            StockDocumentLine::insert(array_map(fn (array $line) => $line + [
                'stock_document_id' => $document->id,
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk));
        }
    }

    //------------------------------------------
    public function updateLines(StockDocument $document, array $values): void
    {
        foreach ($values as $lineId => $fields) {
            $document->lines()->whereKey($lineId)->update($fields);
        }
    }

    //------------------------------------------
    public function delete(StockDocument $document): void
    {
        $document->delete();
    }

    //------------------------------------------
    public function numberExists(int $entityId, string $number): bool
    {
        return StockDocument::where('entity_id', $entityId)->where('number', $number)->exists();
    }

    //------------------------------------------
    public function countOfType(int $entityId, string $type): int
    {
        return StockDocument::where('entity_id', $entityId)->where('type', $type)->count();
    }
}
