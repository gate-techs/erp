<?php

namespace Modules\Accounting\Services;

use Illuminate\Support\Arr;
use Modules\Accounting\Repositories\Contracts\ReportLayoutRepositoryInterface;
use Modules\Accounting\Support\LedgerColumns;

/**
 * How the user arranged a ledger report. The screen, the printed copy and the exported file follow it.
 */
class ReportLayoutService
{
    /** Report => the columns hidden until the user shows them. */
    public const REPORTS = [
        'general-ledger' => ['reference'],
        'account-statement' => [],
    ];

    //--------------------------------------------------
    public function __construct(
        protected ReportLayoutRepositoryInterface $layouts
    ) {}

    //--------------------------------------------------
    /**
     * @return array{columns: string[], hidden: string[], group_by: ?string}  every column in the order of the user
     */
    public function layout(string $report): array
    {
        $saved = once(fn () => $this->layouts->settings((int) auth()->id(), $report));
        $columns = array_values(array_intersect($saved['columns'] ?? [], LedgerColumns::all()));

        return [
            'columns' => [...$columns, ...array_diff(LedgerColumns::all(), $columns)],
            'hidden' => $saved['hidden'] ?? self::REPORTS[$report],
            'group_by' => $saved['group_by'] ?? null,
        ];
    }

    //--------------------------------------------------
    /**
     * Columns to show, without those that would repeat the same value on every line.
     *
     * @param  string[]  $repeated
     * @return string[]
     */
    public function visibleColumns(string $report, array $repeated = []): array
    {
        ['columns' => $columns, 'hidden' => $hidden] = $this->layout($report);
        $visible = array_values(array_diff($columns, $hidden, $repeated));

        return $visible ?: array_values(array_diff($columns, $hidden));
    }

    //--------------------------------------------------
    /**
     * @param  array{columns?: string[], hidden?: string[], group_by?: string}  $changes
     */
    public function save(string $report, array $changes): void
    {
        $settings = [...$this->layout($report), ...Arr::only($changes, ['columns', 'hidden', 'group_by'])];

        $this->layouts->save((int) auth()->id(), $report, $settings);
    }

    //--------------------------------------------------
    public function reset(string $report): void
    {
        $this->layouts->delete((int) auth()->id(), $report);
    }
}
