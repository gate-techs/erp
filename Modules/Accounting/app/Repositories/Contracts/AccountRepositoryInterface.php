<?php

namespace Modules\Accounting\Repositories\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Accounting\Models\Account;

interface AccountRepositoryInterface
{
    //--------------------------------------------------
    public function getAll(array $filters = [], array $with = ['translations', 'parent', 'children']): Collection;

    //--------------------------------------------------
    public function getPaginated(array $filters = [], int $perPage = 15, array $with = ['translations', 'parent']): LengthAwarePaginator;

    //--------------------------------------------------
    /** @param array{entity_id?: int, parent_id?: ?int, account_type?: string, level?: int, nature?: 'group'|'posting', status?: 'active'|'inactive'|'deprecated', search?: string} $filters */
    public function getDataTableQuery(array $filters = []): Builder;

    //--------------------------------------------------
    /** @return int[] the levels that the chart of the entity has */
    public function getLevels(int $entityId): array;

    //--------------------------------------------------
    public function getTree(int $entityId, array $with = ['translations', 'children.translations']): Collection;

    //--------------------------------------------------
    public function findById(int $id, array $with = ['translations', 'parent', 'children']): ?Account;

    //--------------------------------------------------
    public function create(array $data): Account;

    //--------------------------------------------------
    public function update(int|Account $model, array $data): Account;

    //--------------------------------------------------
    public function delete(int|Account $model): bool;
}
