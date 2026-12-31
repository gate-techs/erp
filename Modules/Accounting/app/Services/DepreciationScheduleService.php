<?php

namespace Modules\Accounting\Services;

use Generator;
use Illuminate\Database\Eloquent\Builder;
use Modules\Accounting\Models\FixedAssetDepreciation;
use Modules\Accounting\Repositories\Contracts\DepreciationScheduleRepositoryInterface;

/**
 * Depreciation schedule report. Every asset has an installment each month, which
 * makes tens of thousands of lines a year, so the report opens on the months and
 * lists the installments of one month, of one asset or of a narrow search only.
 */
class DepreciationScheduleService
{
    /** A search finding more installments than this shows their months first. */
    private const SEARCH_LIST_LIMIT = 1000;

    //--------------------------------------------------
    public function __construct(
        protected DepreciationScheduleRepositoryInterface $schedule
    ) {}

    //--------------------------------------------------
    protected function listsInstallments(array $filters, int $linesCount): bool
    {
        return $filters['period'] !== null
            || $filters['asset_id'] !== null
            || ($filters['search'] !== null && $linesCount <= self::SEARCH_LIST_LIMIT);
    }

    //--------------------------------------------------
    /**
     * @return array<string, mixed>
     */
    public function report(array $filters): array
    {
        $summary = $this->schedule->totals($filters);
        $listsInstallments = $this->listsInstallments($filters, $summary['lines_count']);

        return [
            'filters' => $filters,
            'summary' => $summary,
            'searchResult' => $filters['search'] === null ? null : ['count' => $summary['lines_count'], 'is_truncated' => false],
            'listsInstallments' => $listsInstallments,
            'months' => $listsInstallments ? collect() : $this->schedule->months($filters),
        ];
    }

    //--------------------------------------------------
    public function lines(array $filters): Builder
    {
        return $this->schedule->lines($filters);
    }

    //--------------------------------------------------
    public function orderedLines(array $filters): Builder
    {
        return $this->lines($filters)->orderBy('depreciation_date')->orderBy('fixed_asset_id')->orderBy('period_number');
    }

    //--------------------------------------------------
    /**
     * @return string[]
     */
    public function exportHeadings(): array
    {
        return [
            __('Period'), __('Date'), __('Asset Code'), __('Asset Name'), __('Installment'), __('Installments Count'),
            __('Depreciation Amount'), __('Accumulated After'), __('Net Book Value After'), __('Status'), __('Journal Entry'),
        ];
    }

    //--------------------------------------------------
    /**
     * The installments one by one, then their total: the file is written while
     * they are read, whatever their number.
     */
    public function exportRows(array $filters): Generator
    {
        $total = 0.0;

        /** @var FixedAssetDepreciation $line */
        foreach ($this->orderedLines($filters)->cursor() as $line) {
            $amount = round((float) $line->amount, 3);
            $total += $amount;

            yield [
                $line->period_key,
                $line->depreciation_date->format('Y-m-d'),
                $line->asset_code,
                $line->asset_name,
                $line->period_number,
                $line->total_periods,
                $amount,
                round((float) $line->accumulated_after, 3),
                round((float) $line->net_book_value_after, 3),
                $line->status_label,
                $line->entry_number,
            ];
        }

        yield [__('Total'), '', '', '', '', '', round($total, 3)];
    }
}
