<?php

namespace Modules\Accounting\Repositories\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Filters of every method: from_date, to_date, entity_id, cost_center_id,
 * asset_id, period (YYYY-MM) and status; null means all.
 */
interface DepreciationScheduleRepositoryInterface
{
    /**
     * @return array{lines_count: int, total_amount: float, posted_amount: float, pending_amount: float, draft_amount: float}
     */
    public function totals(array $filters): array;

    /** One row per month, with the same amounts as the totals. */
    public function months(array $filters): Collection;

    /** The installments with their asset and journal entry, not ordered. */
    public function lines(array $filters): Builder;
}
