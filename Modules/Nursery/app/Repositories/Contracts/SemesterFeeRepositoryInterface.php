<?php

namespace Modules\Nursery\Repositories\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Nursery\Models\SemesterFee;

interface SemesterFeeRepositoryInterface
{
    /**
     * Get filtered base query for DataTables.
     *
     * @param array<string, mixed> $filters
     */
    public function getDataTableQuery(array $filters = []): Builder;

    /**
     * Find a semester fee by ID with optional relations.
     *
     * @param array<int, string> $with
     */
    public function findById(int $id, array $with = ['translations', 'nursery.translations', 'branch.translations', 'semester.translations', 'stage.translations', 'creator']): ?SemesterFee;

    /**
     * Create a new semester fee record with translations.
     *
     * @param array<string, mixed> $data
     */
    public function create(array $data): SemesterFee;

    /**
     * Update an existing semester fee record with translations.
     *
     * @param array<string, mixed> $data
     */
    public function update(SemesterFee $fee, array $data): SemesterFee;

    /**
     * Soft-delete a semester fee record.
     */
    public function delete(SemesterFee $fee): bool;

    /**
     * Count active / total semester fee records.
     */
    public function countAll(): int;
}
