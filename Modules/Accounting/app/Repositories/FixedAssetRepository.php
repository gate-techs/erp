<?php

namespace Modules\Accounting\Repositories;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Accounting\Enums\FixedAssetStatus;
use Modules\Accounting\Models\FixedAsset;
use Modules\Accounting\Models\FixedAssetDepreciation;
use Modules\Accounting\Repositories\Contracts\FixedAssetRepositoryInterface;

class FixedAssetRepository implements FixedAssetRepositoryInterface
{
    public function getDataTableQuery(array $filters = []): Builder
    {
        $query = FixedAsset::query()->select('accounting_fixed_assets.*');

        if (!empty($filters['entity_id'])) {
            $query->where('accounting_fixed_assets.entity_id', (int) $filters['entity_id']);
        }

        if (!empty($filters['status'])) {
            $query->where('accounting_fixed_assets.status', $filters['status']);
        }

        if (!empty($filters['cost_center_id'])) {
            $query->where('accounting_fixed_assets.cost_center_id', (int) $filters['cost_center_id']);
        }

        return $query;
    }

    public function getSummaryStats(?int $entityId = null): array
    {
        // A draft is not in the register before the accountant activates it
        $baseQuery = FixedAsset::query()
            ->where('status', '!=', FixedAssetStatus::DRAFT->value)
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId));

        $totalCount = (clone $baseQuery)->count();

        $totals = (clone $baseQuery)
            ->where('status', '!=', FixedAssetStatus::DISPOSED->value)
            ->selectRaw('COALESCE(SUM(purchase_cost), 0) as total_cost, COALESCE(SUM(accumulated_depreciation), 0) as total_accumulated')
            ->first();

        $totalCost = round((float) ($totals->total_cost ?? 0), 4);
        $totalAccumulated = round((float) ($totals->total_accumulated ?? 0), 4);

        return [
            'total_count' => $totalCount,
            'total_cost' => $totalCost,
            'total_accumulated' => $totalAccumulated,
            'total_nbv' => round(max(0, $totalCost - $totalAccumulated), 4),
        ];
    }

    public function findWithDetails(int $id): ?FixedAsset
    {
        return FixedAsset::with([
            'entity.translations',
            'category',
            'purchaseInvoiceItem.purchaseInvoice',
            'costCenter.translations',
            'assetAccount.translations',
            'accumulatedDepreciationAccount.translations',
            'depreciationExpenseAccount.translations',
            'paymentAccount.translations',
            'journal.translations',
            'acquisitionJournalEntry',
            'disposalJournalEntry',
            'depreciations.journalEntry',
        ])->find($id);
    }

    public function lock(int $id): FixedAsset
    {
        return FixedAsset::lockForUpdate()->findOrFail($id);
    }

    public function create(array $data): FixedAsset
    {
        return FixedAsset::create($data);
    }

    public function update(FixedAsset $asset, array $data): FixedAsset
    {
        $asset->update($data);

        return $asset->fresh();
    }

    public function delete(FixedAsset $asset): bool
    {
        return (bool) $asset->delete();
    }

    public function insertDepreciationSchedule(array $rows): void
    {
        if (!empty($rows)) {
            FixedAssetDepreciation::insert($rows);
        }
    }

    public function getDueDepreciations(Carbon $asOfDate, ?int $entityId = null): Collection
    {
        return FixedAssetDepreciation::with(['asset.journal'])
            ->where('status', 'pending')
            ->whereDate('depreciation_date', '<=', $asOfDate->toDateString())
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->whereHas('asset', fn ($q) => $q->where('status', FixedAssetStatus::ACTIVE->value))
            ->orderBy('depreciation_date')
            ->orderBy('id')
            ->get();
    }

    public function cancelPendingDepreciations(FixedAsset $asset): int
    {
        return $asset->depreciations()->where('status', 'pending')->update(['status' => 'cancelled']);
    }

    public function hasPendingDepreciations(FixedAsset $asset): bool
    {
        return $asset->depreciations()->where('status', 'pending')->exists();
    }

    public function hasLinkedJournalEntries(FixedAsset $asset): bool
    {
        return (bool) (
            $asset->acquisition_journal_entry_id
            || $asset->disposal_journal_entry_id
            || $asset->depreciations()->whereNotNull('journal_entry_id')->exists()
        );
    }

    public function codeExistsForEntity(int $entityId, string $code): bool
    {
        return FixedAsset::withTrashed()
            ->where('entity_id', $entityId)
            ->where('asset_code', $code)
            ->exists();
    }

    public function countForEntityWithTrashed(int $entityId): int
    {
        return FixedAsset::withTrashed()->where('entity_id', $entityId)->count();
    }
}
