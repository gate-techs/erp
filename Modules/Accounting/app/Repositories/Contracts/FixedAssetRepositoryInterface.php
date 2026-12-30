<?php

namespace Modules\Accounting\Repositories\Contracts;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Accounting\Models\FixedAsset;

interface FixedAssetRepositoryInterface
{
    public function getDataTableQuery(array $filters = []): Builder;

    public function getSummaryStats(?int $entityId = null): array;

    public function findWithDetails(int $id): ?FixedAsset;

    /** The asset, locked until the transaction ends. */
    public function lock(int $id): FixedAsset;

    public function create(array $data): FixedAsset;

    public function update(FixedAsset $asset, array $data): FixedAsset;

    public function delete(FixedAsset $asset): bool;

    public function insertDepreciationSchedule(array $rows): void;

    public function getDueDepreciations(Carbon $asOfDate, ?int $entityId = null): Collection;

    public function cancelPendingDepreciations(FixedAsset $asset): int;

    public function hasPendingDepreciations(FixedAsset $asset): bool;

    public function hasLinkedJournalEntries(FixedAsset $asset): bool;

    public function codeExistsForEntity(int $entityId, string $code): bool;

    public function countForEntityWithTrashed(int $entityId): int;
}
