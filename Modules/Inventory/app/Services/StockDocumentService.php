<?php

namespace Modules\Inventory\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Services\JournalEntryService;
use Modules\Inventory\Models\StockDocument;
use Modules\Inventory\Repositories\Contracts\StockDocumentRepositoryInterface;
use Modules\Inventory\Repositories\Contracts\StockRepositoryInterface;

/** Issues, transfers and counts: saved as drafts, then posted to the stock and the books. */
class StockDocumentService
{
    public const MAX_LINES = 2000;

    private const PREFIXES = [
        StockDocument::TYPE_ISSUE => 'ISS',
        StockDocument::TYPE_TRANSFER => 'TRF',
        StockDocument::TYPE_COUNT => 'CNT',
        StockDocument::TYPE_OPENING => 'OPN',
    ];

    public function __construct(
        protected StockDocumentRepositoryInterface $repository,
        protected StockRepositoryInterface $stock,
        protected StockService $stockService,
        protected StockPlanService $plans,
        protected JournalEntryService $journalEntries
    ) {}

    //------------------------------------------
    /** @param string[] $types */
    public function getDataTableQuery(array $types, array $filters = []): Builder
    {
        return $this->repository->getDataTableQuery($types, $filters);
    }

    //------------------------------------------
    public function findWithDetails(int $id): StockDocument
    {
        return $this->repository->findWithDetails($id) ?? abort(404);
    }

    //------------------------------------------
    /** Saves a new draft, or the changes of one. */
    public function saveDraft(?StockDocument $document, int $entityId, string $type, array $data, array $lines, ?int $userId): StockDocument
    {
        return DB::transaction(function () use ($document, $entityId, $type, $data, $lines, $userId) {
            $document = $document ? $this->lockDraft($document) : null;
            $warehouseId = (int) $data['warehouse_id'];
            $toWarehouseId = $type === StockDocument::TYPE_TRANSFER ? (int) $data['to_warehouse_id'] : null;

            $this->validateWarehouses($entityId, $warehouseId, $toWarehouseId);
            $isCount = in_array($type, StockDocument::COUNTS, true);
            $rows = $isCount
                ? $this->countLines($lines, $warehouseId)
                : $this->movementLines($lines, $entityId, $type === StockDocument::TYPE_ISSUE);

            $fields = [
                'document_date' => $data['document_date'],
                'warehouse_id' => $warehouseId,
                'to_warehouse_id' => $toWarehouseId,
                // A transfer keeps the cost center of each of its warehouses
                'cost_center_id' => $type === StockDocument::TYPE_TRANSFER ? null : (($data['cost_center_id'] ?? null) ?: null),
                'issue_reason_id' => $type === StockDocument::TYPE_ISSUE ? (($data['issue_reason_id'] ?? null) ?: null) : null,
                'recipient' => $isCount ? null : ($data['recipient'] ?? null),
                // Only an opening count can leave the books alone: they may already have its value
                'makes_entry' => $type !== StockDocument::TYPE_OPENING || !empty($data['makes_entry']),
                'notes' => $data['notes'] ?? null,
                'updated_by' => $userId,
            ];

            $document = $document
                ? $this->repository->update($document, $fields)
                : $this->repository->create($fields + [
                    'entity_id' => $entityId,
                    'type' => $type,
                    'number' => $this->nextNumber($entityId, $type),
                    'status' => StockDocument::STATUS_DRAFT,
                    'created_by' => $userId,
                ]);
            $this->repository->replaceLines($document, $rows);

            return $document;
        });
    }

    //------------------------------------------
    public function deleteDraft(StockDocument $document): void
    {
        DB::transaction(fn () => $this->repository->delete($this->lockDraft($document)));
    }

    //------------------------------------------
    /** What posting the draft would do, and what stops it. */
    public function preview(StockDocument $document): array
    {
        return $this->plans->of($document);
    }

    //------------------------------------------
    public function post(StockDocument $document, ?int $userId): StockDocument
    {
        return DB::transaction(function () use ($document, $userId) {
            $this->lockDraft($document);
            $document = $this->findWithDetails($document->id);
            $plan = $this->plans->of($document, true);

            if ($plan['errors']) {
                throw ValidationException::withMessages(['lines' => $plan['errors']]);
            }

            $this->stockService->save($plan['layers']);
            $this->repository->updateLines($document, $plan['lines']);
            $this->stock->addMovements($plan['movements']);

            return $this->repository->update($document, [
                'status' => StockDocument::STATUS_POSTED,
                'total_amount' => $plan['total'],
                'journal_entry_id' => $plan['entry'] ? $this->createEntry($document, $plan, $userId) : null,
                'posted_by' => $userId,
                'posted_at' => now(),
                'updated_by' => $userId,
            ]);
        });
    }

    //------------------------------------------
    /** Balance of the inventory account of the warehouse, to compare an opening count with. */
    public function bookValue(StockDocument $document): ?float
    {
        $accountId = $this->stock->inventoryAccounts($document->entity_id, [], [$document->warehouse_id])['warehouses'][$document->warehouse_id] ?? null;

        return $accountId ? $this->stock->accountBalance($accountId, $document->document_date->toDateString()) : null;
    }

    //------------------------------------------
    private function createEntry(StockDocument $document, array $plan, ?int $userId): int
    {
        $narration = implode(' — ', array_filter([
            "{$document->type_label} {$document->number}",
            $document->to_warehouse_id
                ? __('from :from to :to', ['from' => $document->warehouse->name, 'to' => $document->toWarehouse->name])
                : $document->warehouse->name,
            $document->issueReason?->name,
            $document->recipient,
            trim((string) $document->notes),
        ]));
        $rules = collect($plan['rules']);

        return $this->journalEntries->create([
            'entity_id' => $document->entity_id,
            'journal_id' => $rules->first()->journal_id,
            'entry_date' => $document->document_date->toDateString(),
            'accounting_date' => $document->document_date->toDateString(),
            'reference' => $document->number,
            'entry_type' => JournalEntryType::STOCK->value,
            'narration' => $narration,
            'post_immediately' => $rules->every(fn ($rule) => $rule->auto_post),
        ], array_map(fn (array $line, int $order) => $line + [
            'description' => $narration,
            'line_order' => $order + 1,
        ], $plan['entry'], array_keys($plan['entry'])), $userId)->id;
    }

    //------------------------------------------
    private function lockDraft(StockDocument $document): StockDocument
    {
        $document = $this->repository->lock($document->id);

        if (!$document->isDraft()) {
            throw ValidationException::withMessages(['status' => __('This document is already posted, so it cannot be changed.')]);
        }

        return $document;
    }

    //------------------------------------------
    private function nextNumber(int $entityId, string $type): string
    {
        $count = $this->repository->countOfType($entityId, $type);

        do {
            $number = self::PREFIXES[$type] . '-' . now()->format('Y') . '-' . str_pad((string) ++$count, 4, '0', STR_PAD_LEFT);
        } while ($this->repository->numberExists($entityId, $number));

        return $number;
    }

    //------------------------------------------
    private function validateWarehouses(int $entityId, int $warehouseId, ?int $toWarehouseId): void
    {
        foreach (array_filter(['warehouse_id' => $warehouseId, 'to_warehouse_id' => $toWarehouseId]) as $field => $id) {
            if (!$this->stock->findWarehouse($entityId, $id)) {
                throw ValidationException::withMessages([$field => __('Choose an active warehouse of this entity.')]);
            }
        }

        if ($warehouseId === $toWarehouseId) {
            throw ValidationException::withMessages(['to_warehouse_id' => __('Choose two different warehouses.')]);
        }
    }

    //------------------------------------------
    private function movementLines(array $lines, int $entityId, bool $hasAccounts): array
    {
        $this->validateItems($lines);
        $accountIds = $hasAccounts ? array_unique(array_filter(array_map(fn (array $line) => (int) ($line['expense_account_id'] ?? 0), $lines))) : [];

        if (array_diff($accountIds, $this->stock->postingAccountIds($entityId, $accountIds))) {
            throw ValidationException::withMessages(['lines' => __('An account of the lines cannot be used in this entity.')]);
        }

        return array_map(function (array $line) use ($hasAccounts) {
            $quantity = round((float) ($line['quantity'] ?? 0), 4);

            if ($quantity <= 0) {
                throw ValidationException::withMessages(['lines' => __('Every line needs a quantity greater than zero.')]);
            }

            return [
                'item_id' => (int) $line['item_id'],
                'quantity' => $quantity,
                'expense_account_id' => $hasAccounts ? ((int) ($line['expense_account_id'] ?? 0) ?: null) : null,
                'notes' => ($line['notes'] ?? null) ?: null,
            ];
        }, $lines);
    }

    //------------------------------------------
    /** The recorded stock is read again on every save: the difference is always against today's stock. */
    private function countLines(array $lines, int $warehouseId): array
    {
        $this->validateItems($lines);
        $itemIds = array_map(fn (array $line) => (int) $line['item_id'], $lines);

        if (count($itemIds) !== count(array_unique($itemIds))) {
            throw ValidationException::withMessages(['lines' => __('An item can be counted once in the same count.')]);
        }

        $stock = $this->stock->stockOf($itemIds, [$warehouseId]);
        $number = fn ($value) => $value === null || $value === '' ? null : round((float) $value, 4);

        return array_map(function (array $line) use ($stock, $warehouseId, $number) {
            $recorded = $stock["{$line['item_id']}|$warehouseId"]['quantity'] ?? 0.0;
            $counted = $number($line['counted_quantity'] ?? null);

            return [
                'item_id' => (int) $line['item_id'],
                'system_quantity' => $recorded,
                'counted_quantity' => $counted,
                'quantity' => $counted === null ? null : round($counted - $recorded, 4),
                'unit_cost' => $number($line['unit_cost'] ?? null),
                'notes' => ($line['notes'] ?? null) ?: null,
            ];
        }, $lines);
    }

    //------------------------------------------
    private function validateItems(array $lines): void
    {
        $itemIds = array_unique(array_map(fn (array $line) => (int) $line['item_id'], $lines));

        if (count($this->stock->stockItemIds($itemIds)) !== count($itemIds)) {
            throw ValidationException::withMessages(['lines' => __('An item of the lines was not found, or is a fixed asset that has no stock.')]);
        }
    }
}
