<?php

namespace Modules\Accounting\Repositories\Contracts;

use Illuminate\Support\Collection;

interface StatementRepositoryInterface
{
    /**
     * Every account of the entity, inactive ones too, by its code and keyed by its id.
     */
    public function accounts(?int $entityId): Collection;

    /**
     * Debit less credit of every account in each of the periods.
     *
     * @param  array<int, array{0: ?string, 1: string}>  $periods  first and last day, that never overlap; without a first day it starts with the books
     * @param  string|null  $by  "cost_center" to split each amount by it as well
     * @return Collection<int, object{account_id: int, period: int, part: ?int, net: string}>
     */
    public function sums(array $filters, array $periods, ?string $by = null, bool $withClosing = true): Collection;
}
