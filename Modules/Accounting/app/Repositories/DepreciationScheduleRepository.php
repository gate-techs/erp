<?php

namespace Modules\Accounting\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Accounting\Models\FixedAsset;
use Modules\Accounting\Models\FixedAssetDepreciation;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Repositories\Concerns\SearchesByWords;
use Modules\Accounting\Repositories\Contracts\DepreciationScheduleRepositoryInterface;

class DepreciationScheduleRepository implements DepreciationScheduleRepositoryInterface
{
    use SearchesByWords;

    // Rounded line by line, so a total is always the sum of the amounts shown
    private const SUMS = "COUNT(*) as lines_count,
        COALESCE(SUM(ROUND(amount, 3)), 0) as total_amount,
        COALESCE(SUM(CASE WHEN status = 'posted' THEN ROUND(amount, 3) END), 0) as posted_amount,
        COALESCE(SUM(CASE WHEN status = 'pending' THEN ROUND(amount, 3) END), 0) as pending_amount,
        COALESCE(SUM(CASE WHEN status = 'draft' THEN ROUND(amount, 3) END), 0) as draft_amount";

    //--------------------------------------------------
    public function totals(array $filters): array
    {
        $sums = $this->filtered($filters)->selectRaw(self::SUMS)->toBase()->first();

        return ['lines_count' => (int) $sums->lines_count] + array_map('floatval', (array) $sums);
    }

    //--------------------------------------------------
    public function months(array $filters): Collection
    {
        return $this->filtered($filters)
            ->selectRaw('period_key, ' . self::SUMS)
            ->groupBy('period_key')
            ->orderBy('period_key')
            ->toBase()
            ->get();
    }

    //--------------------------------------------------
    public function lines(array $filters): Builder
    {
        $table = (new FixedAssetDepreciation())->getTable();

        return $this->filtered($filters)
            ->leftJoin('accounting_fixed_assets as assets', 'assets.id', '=', "{$table}.fixed_asset_id")
            ->leftJoin('journal_entries as entries', 'entries.id', '=', "{$table}.journal_entry_id")
            ->select([
                "{$table}.*",
                'assets.asset_code',
                'assets.name as asset_name',
                'assets.useful_life_months as total_periods',
                'entries.entry_number',
            ]);
    }

    //--------------------------------------------------
    protected function filtered(array $filters): Builder
    {
        $query = FixedAssetDepreciation::query();
        $column = fn (string $name) => $query->qualifyColumn($name);

        return $query
            ->whereBetween($column('depreciation_date'), [$filters['from_date'], $filters['to_date']])
            ->when($filters['entity_id'], fn ($q, $id) => $q->where($column('entity_id'), $id))
            ->when($filters['cost_center_id'], fn ($q, $id) => $q->whereHas('asset', fn ($asset) => $asset->where('cost_center_id', $id)))
            ->when($filters['asset_id'], fn ($q, $id) => $q->where($column('fixed_asset_id'), $id))
            ->when($filters['period'], fn ($q, $period) => $q->where($column('period_key'), $period))
            ->when($filters['status'], fn ($q, $status) => $q->where($column('status'), $status))
            ->when($filters['search'], fn ($q, $search) => $this->whereEveryWord($q, $search, fn ($word, string $like) => $word
                ->whereIn($column('fixed_asset_id'), FixedAsset::query()->select('id')->whereAny(['asset_code', 'name'], 'like', $like))
                ->orWhereIn($column('journal_entry_id'), JournalEntry::query()->select('id')->whereAny(['entry_number', 'narration'], 'like', $like))));
    }
}
