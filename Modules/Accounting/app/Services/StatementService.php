<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\Accounting\Enums\AccountType;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Repositories\Contracts\CostCenterRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\FiscalYearRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\StatementRepositoryInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The income statement, the balance sheet and the trial balance as one tree of accounts, with a
 * column for each period or cost center and, when asked, the year before next to it.
 *
 * Amounts are read as debit less credit. A section that is normally in credit turns the sign.
 */
class StatementService
{
    public const INCOME_STATEMENT = 'income-statement';

    public const BALANCE_SHEET = 'balance-sheet';

    public const TRIAL_BALANCE = 'trial-balance';

    /** What the columns are, besides one total column. */
    public const COLUMNS = ['month', 'quarter', 'year', 'cost_center'];

    /** More periods than this do not fit a report: the last ones are shown. */
    private const MOST_PERIODS = 24;

    private const ZERO = 0.0005;

    //--------------------------------------------------
    public function __construct(
        protected StatementRepositoryInterface $statements,
        protected FiscalYearRepositoryInterface $fiscalYears,
        protected CostCenterRepositoryInterface $costCenters
    ) {}

    //--------------------------------------------------
    /**
     * @return array{columns: array, rows: array, filters: array, is_balanced: bool}
     */
    public function report(string $report, array $input): array
    {
        $filters = $this->filters($report, $input);
        $accounts = $this->statements->accounts($filters['entity_id']);
        [$columns, $amounts] = $this->amounts($report, $filters);

        $rows = match ($report) {
            self::INCOME_STATEMENT => $this->incomeStatement($accounts, $amounts, $filters),
            self::BALANCE_SHEET => $this->balanceSheet($accounts, $amounts, $filters),
            self::TRIAL_BALANCE => $this->trialBalance($accounts, $amounts, $filters),
        };

        $difference = collect($rows)->firstWhere('key', 'difference');

        return [
            'columns' => $columns,
            'rows' => $this->withCalculatedColumns($rows, $columns),
            'filters' => $filters,
            'is_balanced' => ! $difference || $this->isEmpty($difference['values']),
        ];
    }

    //--------------------------------------------------
    /**
     * Rows down to a level, for the printed copy and the exported file.
     */
    public function rowsToLevel(array $rows, int $level): array
    {
        return $level > 0 ? array_values(array_filter($rows, fn (array $row) => $row['depth'] < $level)) : $rows;
    }

    //--------------------------------------------------
    public function export(string $report, array $input): StreamedResponse
    {
        $data = $this->report($report, $input);

        return response()->streamDownload(function () use ($data, $input) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, [__('Code'), __('Account'), __('Level'), ...array_column($data['columns'], 'label')]);

            foreach ($this->rowsToLevel($data['rows'], (int) ($input['level'] ?? 0)) as $row) {
                fputcsv($file, [
                    $row['code'],
                    $row['label'],
                    $row['depth'] + 1,
                    ...array_map(fn (array $column) => $row['values'][$column['key']] ?? '', $data['columns']),
                ]);
            }

            fclose($file);
        }, str_replace('-', '_', $report) . '_' . now()->format('Y_m_d_His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    //--------------------------------------------------
    /**
     * Balance today of every account with everything below it, on its normal side.
     *
     * @return array<int, array{amount: float, is_opposite: bool}>  keyed by account id
     */
    public function accountBalances(int $entityId): array
    {
        $accounts = $this->statements->accounts($entityId);
        $balances = array_fill_keys($accounts->keys()->all(), 0.0);

        foreach ($this->statements->sums(['entity_id' => $entityId], [[null, today()->toDateString()]]) as $sum) {
            foreach ($this->withParents($accounts->get($sum->account_id), $accounts) as $account) {
                $balances[$account->id] += (float) $sum->net;
            }
        }

        return $accounts->map(function (Account $account) use ($balances) {
            $amount = round($account->normal_balance === 'credit' ? -$balances[$account->id] : $balances[$account->id], 3);

            return ['amount' => abs($amount), 'is_opposite' => $amount < 0];
        })->all();
    }

    //--------------------------------------------------
    protected function filters(string $report, array $input): array
    {
        $columns = in_array($input['columns'] ?? null, self::COLUMNS, true) ? $input['columns'] : null;
        $isPeriods = in_array($columns, ['month', 'quarter', 'year'], true);
        $isBalances = $report !== self::INCOME_STATEMENT;
        $to = $input['to_date'] ?? null ?: today()->toDateString();

        return [
            'entity_id' => (int) ($input['entity_id'] ?? 0) ?: null,
            'cost_center_id' => (int) ($input['cost_center_id'] ?? 0) ?: null,
            'journal_id' => (int) ($input['journal_id'] ?? 0) ?: null,
            'from_date' => $input['from_date'] ?? null ?: Carbon::parse($to)->startOfYear()->toDateString(),
            'to_date' => $to,
            'status' => $input['status'] ?? 'posted',
            'hide_zero' => ! in_array((string) ($input['hide_zero'] ?? '1'), ['0', 'false', 'no'], true),
            'columns' => $columns,
            // Balances build up from period to period unless their movement alone was asked for
            'is_cumulative' => $isPeriods ? ($input['basis'] ?? ($isBalances ? 'cumulative' : 'separate')) === 'cumulative' : $isBalances,
            // The columns of years are already next to each other
            'compare' => ($input['compare'] ?? null) === 'previous_year' && $columns !== 'year',
        ];
    }

    //==================================================
    // Columns
    //==================================================
    /**
     * The columns, and the debit less credit of each account in each of them.
     *
     * @return array{0: array, 1: array<int, array<string, float>>}
     */
    protected function amounts(string $report, array $filters): array
    {
        $isBalances = $report !== self::INCOME_STATEMENT;
        $by = $filters['columns'] === 'cost_center' ? 'cost_center' : null;
        $periods = $this->periods($filters);
        $amounts = [];
        $found = [];

        foreach ($filters['compare'] ? ['' => $periods, 'previous_' => array_map($this->yearBefore(...), $periods)] : ['' => $periods] as $prefix => $these) {
            // What was there before the first period, for balances that build up
            $ranges = $isBalances && $filters['is_cumulative']
                ? [[null, Carbon::parse($these[0][0])->subDay()->toDateString()], ...$these]
                : $these;
            $before = count($ranges) - count($these);
            $sums = $this->statements->sums($filters, $ranges, $by, $isBalances);

            foreach ($sums as $sum) {
                if ($by) {
                    $found[(int) $sum->part] = true;
                    $keys = ["{$prefix}part_" . (int) $sum->part, "{$prefix}total"];
                } else {
                    $first = max(0, $sum->period - $before);
                    $last = $filters['is_cumulative'] ? count($these) - 1 : $first;
                    $keys = array_map(fn (int $index) => "{$prefix}period_{$index}", range($first, $last));
                    if (! $filters['is_cumulative']) {
                        $keys[] = "{$prefix}total";
                    }
                }

                foreach ($keys as $key) {
                    $amounts[$sum->account_id][$key] = ($amounts[$sum->account_id][$key] ?? 0.0) + (float) $sum->net;
                }
            }
        }

        return [$this->columns($report, $filters, $periods, $by ? $this->parts(array_keys($found)) : []), $amounts];
    }

    //--------------------------------------------------
    /**
     * @return array<int, array{0: string, 1: string}>
     */
    protected function periods(array $filters): array
    {
        [$from, $to] = [$filters['from_date'], $filters['to_date']];

        if ($filters['columns'] === 'year') {
            $years = $filters['entity_id'] ? $this->fiscalYears->getAll(['entity_id' => $filters['entity_id']]) : collect();
            $periods = $years
                ->map(fn ($year) => [Carbon::parse($year->start_date)->toDateString(), min(Carbon::parse($year->end_date)->toDateString(), $to)])
                ->filter(fn (array $year) => $year[0] <= $to)
                ->sortBy(0)
                ->values()
                ->all();

            // Entities have different years, so together they are read by calendar years
            return $periods ?: array_map(
                fn (int $year) => ["{$year}-01-01", min("{$year}-12-31", $to)],
                range((int) substr($to, 0, 4) - 4, (int) substr($to, 0, 4))
            );
        }

        $months = ['month' => 1, 'quarter' => 3][$filters['columns']] ?? null;
        if (! $months || $from > $to) {
            return [[min($from, $to), $to]];
        }

        // Quarters are counted from the first month of the report, which is that of the fiscal year
        $periods = [];
        for ($start = Carbon::parse($from); $start->toDateString() <= $to; $start = $next) {
            $next = $start->copy()->startOfMonth()->addMonths($months);
            $periods[] = [$start->toDateString(), min($next->copy()->subDay()->toDateString(), $to)];
        }

        return array_slice($periods, -self::MOST_PERIODS);
    }

    //--------------------------------------------------
    /** @param array{0: string, 1: string} $period */
    protected function yearBefore(array $period): array
    {
        $end = Carbon::parse($period[1]);
        $before = $end->copy()->subYearNoOverflow();

        return [
            Carbon::parse($period[0])->subYearNoOverflow()->toDateString(),
            ($end->isLastOfMonth() ? $before->endOfMonth() : $before)->toDateString(),
        ];
    }

    //--------------------------------------------------
    /**
     * Names of the cost centers that have amounts, those without one last.
     *
     * @param  int[]  $ids
     * @return array<int, string>
     */
    protected function parts(array $ids): array
    {
        $parts = $this->costCenters->all()->pluck('name', 'id')->only($ids)->all();
        foreach (array_diff($ids, array_keys($parts)) as $id) {
            $parts[$id] = $id ? "#{$id}" : __('Without a cost center');
        }

        return $parts;
    }

    //--------------------------------------------------
    /**
     * key, label, kind (amount, change, change_percent or share), and "query": what opens the column in the ledger.
     */
    protected function columns(string $report, array $filters, array $periods, array $parts): array
    {
        $columns = [];

        foreach ($parts as $id => $name) {
            $columns[] = [
                'key' => "part_{$id}",
                'label' => $name,
                'query' => ['cost_center_id' => $id ?: 'none'],
                'period' => $periods[0],
            ];
        }

        if (! $parts) {
            foreach ($periods as $index => $period) {
                $columns[] = ['key' => "period_{$index}", 'label' => $this->periodLabel($report, $filters, $period), 'query' => [], 'period' => $period];
            }
        }

        if ($parts || (count($periods) > 1 && ! $filters['is_cumulative'])) {
            $columns[] = ['key' => 'total', 'label' => __('Total'), 'query' => [], 'period' => [$periods[0][0], end($periods)[1]]];
        }

        $all = [];
        foreach ($columns as $index => $column) {
            $all[] = $this->column($column, $filters);

            if ($filters['compare']) {
                $before = $this->yearBefore($column['period']);
                $label = $parts || $column['key'] === 'total' ? $column['label'] . ' - ' . __('Previous year') : $this->periodLabel($report, $filters, $before);
                $all[] = $this->column([...$column, 'key' => 'previous_' . $column['key'], 'label' => $label, 'period' => $before], $filters);

                if ($index === array_key_last($columns)) {
                    $all[] = ['key' => 'change', 'of' => $column['key'], 'label' => __('Change'), 'kind' => 'change', 'query' => null];
                    $all[] = ['key' => 'change_percent', 'of' => $column['key'], 'label' => __('Change %'), 'kind' => 'change_percent', 'query' => null];
                }
            }
        }

        if (count($all) === 1 && $report !== self::TRIAL_BALANCE) {
            $all[] = ['key' => 'share', 'of' => $all[0]['key'], 'label' => __('Percentage %'), 'kind' => 'share', 'query' => null];
        }

        return $all;
    }

    //--------------------------------------------------
    protected function column(array $column, array $filters): array
    {
        [$from, $to] = $column['period'];

        return [
            'key' => $column['key'],
            'label' => $column['label'],
            'kind' => 'amount',
            'query' => $column['query'] === null ? null : [
                'from_date' => $filters['is_cumulative'] ? min($filters['from_date'], $from) : $from,
                'to_date' => $to,
                'fiscal_year_id' => 'all',
                ...$column['query'],
            ],
        ];
    }

    //--------------------------------------------------
    protected function periodLabel(string $report, array $filters, array $period): string
    {
        [$from, $to] = array_map(Carbon::parse(...), $period);

        return match (true) {
            $filters['columns'] === 'year' => implode('/', array_unique([$from->year, $from->copy()->addYear()->subDay()->year])),
            $filters['columns'] === 'month' => $from->translatedFormat('F Y'),
            $filters['columns'] === 'quarter' => $from->format('m/Y') . ' - ' . $to->format('m/Y'),
            $report === self::INCOME_STATEMENT => $from->toDateString() . ' - ' . $to->toDateString(),
            default => __('Balance on :date', ['date' => $to->toDateString()]),
        };
    }

    //--------------------------------------------------
    /**
     * Change against the year before, and share of the revenue or of the assets.
     */
    protected function withCalculatedColumns(array $rows, array $columns): array
    {
        $base = collect($rows)->firstWhere('is_base', true)['values'] ?? [];

        foreach ($rows as &$row) {
            $raw = $row['values'];
            $row['values'] = [];

            foreach ($columns as $column) {
                $now = $raw[$column['of'] ?? $column['key']] ?? 0.0;
                $before = isset($column['of']) ? $raw['previous_' . $column['of']] ?? 0.0 : 0.0;
                $whole = isset($column['of']) ? $base[$column['of']] ?? 0.0 : 0.0;

                $row['values'][$column['key']] = match ($column['kind']) {
                    // Adding zero turns "-0" into 0
                    'amount' => round($now, 3) + 0.0,
                    'change' => round($now - $before, 3) + 0.0,
                    'change_percent' => abs($before) < self::ZERO ? null : round(($now - $before) / abs($before) * 100, 2),
                    'share' => abs($whole) < self::ZERO ? null : round($now / $whole * 100, 2),
                };
            }
        }

        return $rows;
    }

    //==================================================
    // Sections
    //==================================================
    protected function incomeStatement(Collection $accounts, array $amounts, array $filters): array
    {
        $codes = config('accounting.statements.income_statement');
        $sectionOf = fn (Account $account) => match ($account->account_type) {
            AccountType::INCOME => $this->namedSection($account, $accounts, $codes) ?? 'revenue',
            AccountType::EXPENSE => $this->namedSection($account, $accounts, $codes) ?? 'operating_expenses',
            default => null,
        };
        $members = $this->bySection($accounts, $sectionOf);
        $section = fn (string $key, string $label, int $sign) => $this->section($key, $label, $sign, $members, $accounts, $amounts, $filters, $codes[$key] ?? []);

        $revenue = $section('revenue', __('Revenues'), -1);
        $deductions = $section('deductions', __('Less: discounts and refunds'), 1);
        $costs = $section('direct_costs', __('Less: direct costs'), 1);
        $expenses = $section('operating_expenses', __('Less: operating and administrative expenses'), 1);
        $finance = $section('finance_costs', __('Less: finance costs'), 1);

        $net = $this->add($revenue[0]['values'], $deductions[0]['values'], -1);
        $gross = $this->add($net, $costs[0]['values'], -1);
        $operating = $this->add($gross, $expenses[0]['values'], -1);
        $profit = $this->add($operating, $finance[0]['values'], -1);

        return [
            ...$revenue,
            ...$deductions,
            $this->total('net_revenue', __('Net revenue'), $net, ['is_base' => true]),
            ...$costs,
            $this->total('gross_profit', __('Gross profit'), $gross),
            ...$expenses,
            $this->total('operating_profit', __('Operating profit'), $operating),
            ...$finance,
            $this->total('net_profit', __('Net profit (loss)'), $profit, ['is_final' => true, 'account_set' => 'profit']),
        ];
    }

    //--------------------------------------------------
    protected function balanceSheet(Collection $accounts, array $amounts, array $filters): array
    {
        $codes = config('accounting.statements.balance_sheet');
        $sectionOf = fn (Account $account) => $this->namedSection($account, $accounts, $codes) ?? match ($account->account_type) {
            AccountType::ASSET => 'non_current_assets',
            AccountType::LIABILITY => 'non_current_liabilities',
            AccountType::EQUITY => 'equity',
            AccountType::INCOME, AccountType::EXPENSE => 'profit',
            default => null,
        };
        $members = $this->bySection($accounts, $sectionOf);
        $section = fn (string $key, string $label, int $sign) => $this->section($key, $label, $sign, $members, $accounts, $amounts, $filters, $codes[$key] ?? []);

        $currentAssets = $section('current_assets', __('Current assets'), 1);
        $otherAssets = $section('non_current_assets', __('Non-current assets'), 1);
        $clearing = $section('clearing', __('Clearing accounts (not settled yet)'), 1);
        $currentLiabilities = $section('current_liabilities', __('Current liabilities'), -1);
        $otherLiabilities = $section('non_current_liabilities', __('Non-current liabilities'), -1);
        $equity = $section('equity', __('Equity'), -1);

        $profit = [];
        foreach ($members['profit'] ?? [] as $account) {
            $profit = $this->add($profit, $amounts[$account->id] ?? [], -1);
        }
        $equity[0]['values'] = $this->add($equity[0]['values'], $profit);
        $equity[0]['has_children'] = true;
        $equity[] = $this->row('profit', 'account', __('Net profit not distributed yet'), $profit, ['depth' => 1, 'account_set' => 'profit']);

        $assets = $this->add($currentAssets[0]['values'], $otherAssets[0]['values']);
        $withClearing = $this->add($assets, $clearing[0]['values']);
        $liabilities = $this->add($currentLiabilities[0]['values'], $otherLiabilities[0]['values']);
        $all = $this->add($liabilities, $equity[0]['values']);
        $difference = $this->add($withClearing, $all, -1);
        $hasClearing = ! $this->isEmpty($clearing[0]['values']);

        return [
            ...$currentAssets,
            ...$otherAssets,
            $this->total('total_assets', __('Total Assets'), $assets, ['is_base' => true, 'is_final' => ! $hasClearing]),
            ...($hasClearing ? [
                ...$clearing,
                $this->total('assets_and_clearing', __('Total assets and clearing accounts'), $withClearing, ['is_final' => true]),
            ] : []),
            ...$currentLiabilities,
            ...$otherLiabilities,
            $this->total('total_liabilities', __('Total Liabilities'), $liabilities),
            ...$equity,
            $this->total('liabilities_and_equity', __('Total Liabilities & Equity'), $all, ['is_final' => true]),
            ...($this->isEmpty($difference) ? [] : [$this->total('difference', __('Difference'), $difference)]),
        ];
    }

    //--------------------------------------------------
    protected function trialBalance(Collection $accounts, array $amounts, array $filters): array
    {
        [$whole, $rows] = [
            [],
            $this->tree($accounts, $accounts, $amounts, 1, 0, $filters['hide_zero'], []),
        ];
        foreach ($amounts as $values) {
            $whole = $this->add($whole, $values);
        }

        return [...$rows, $this->total('difference', __('Total debit less credit'), $whole, ['is_final' => true])];
    }

    //--------------------------------------------------
    /**
     * The section that names the account or the nearest account above it.
     *
     * @param  array<string, string[]>  $codes
     */
    protected function namedSection(Account $account, Collection $accounts, array $codes): ?string
    {
        foreach ($this->withParents($account, $accounts) as $one) {
            foreach ($codes as $section => $named) {
                if (in_array($one->code, $named, true)) {
                    return $section;
                }
            }
        }

        return null;
    }

    //--------------------------------------------------
    /** @return array<string, Collection<int, Account>> */
    protected function bySection(Collection $accounts, callable $sectionOf): array
    {
        return $accounts->groupBy(fn (Account $account) => $sectionOf($account) ?? '', true)->except('')->all();
    }

    //--------------------------------------------------
    /**
     * The row of the section with its total, then the tree of its accounts.
     *
     * @param  string[]  $ownCodes  accounts that are the section itself, so they are not repeated under it
     */
    protected function section(string $key, string $label, int $sign, array $members, Collection $accounts, array $amounts, array $filters, array $ownCodes): array
    {
        $own = $members[$key] ?? collect();
        $total = [];
        foreach ($own as $account) {
            $total = $this->add($total, $amounts[$account->id] ?? [], $sign);
        }

        // An account above this section may also be above another: its amount here is not all it has
        $elsewhere = collect($members)->except($key)->flatMap(fn (Collection $others) => $others->filter(fn (Account $account) => ! empty($amounts[$account->id])))
            ->flatMap(fn (Account $account) => array_map(fn (Account $one) => $one->id, $this->withParents($account, $accounts)))
            ->flip()->all();

        $rows = $this->tree($own, $accounts, $amounts, $sign, 1, $filters['hide_zero'], $elsewhere, $ownCodes);

        return [$this->row($key, 'section', $label, $total, ['has_children' => (bool) $rows]), ...$rows];
    }

    //--------------------------------------------------
    /**
     * Accounts under the accounts above them, each with the sum of what is below it.
     *
     * @param  Collection<int, Account>  $members  the accounts whose amounts count
     * @param  array<int, mixed>  $elsewhere  ids of accounts with amounts outside these members
     */
    protected function tree(Collection $members, Collection $accounts, array $amounts, int $sign, int $depth, bool $hideZero, array $elsewhere, array $ownCodes = []): array
    {
        $values = [];
        foreach ($members as $account) {
            if (! $hideZero && ($account->is_active || isset($amounts[$account->id]))) {
                $values[$account->id] ??= [];
            }
            if (empty($amounts[$account->id])) {
                continue;
            }
            foreach ($this->withParents($account, $accounts) as $one) {
                $values[$one->id] = $this->add($values[$one->id] ?? [], $amounts[$account->id], $sign);
            }
        }

        if (! $hideZero) {
            foreach (array_keys($values) as $id) {
                foreach ($this->withParents($accounts[$id], $accounts) as $one) {
                    $values[$one->id] ??= [];
                }
            }
        }

        $shown = $accounts->filter(fn (Account $account) => isset($values[$account->id]) && (! $hideZero || ! $this->isEmpty($values[$account->id])));
        $children = $shown->groupBy(fn (Account $account) => $shown->has($account->parent_id) ? $account->parent_id : 0);
        $rows = [];

        $visit = function (int $parentId, int $depth) use (&$visit, &$rows, $children, $values, $amounts, $elsewhere, $ownCodes): void {
            foreach ($children->get($parentId, []) as $account) {
                $hasChildren = $children->has($account->id);
                $isSection = $depth > 0 && $hasChildren && empty($amounts[$account->id])
                    && (! $account->parent_id || in_array($account->code, $ownCodes, true));

                if (! $isSection) {
                    $rows[] = $this->row("account_{$account->id}", $hasChildren ? 'group' : 'account', $account->name, $values[$account->id], [
                        'code' => $account->code,
                        'depth' => $depth,
                        'has_children' => $hasChildren,
                        'account_id' => isset($elsewhere[$account->id]) ? null : $account->id,
                    ]);
                }

                $visit($account->id, $isSection ? $depth : $depth + 1);
            }
        };
        $visit(0, $depth);

        return $rows;
    }

    //--------------------------------------------------
    /** @return Account[] the account, then those above it, nearest first */
    protected function withParents(?Account $account, Collection $accounts): array
    {
        $all = [];
        while ($account) {
            $all[] = $account;
            $account = $account->parent_id ? $accounts->get($account->parent_id) : null;
        }

        return $all;
    }

    //--------------------------------------------------
    protected function row(string $key, string $type, string $label, array $values, array $more = []): array
    {
        return [
            'key' => $key, 'type' => $type, 'code' => '', 'label' => $label, 'values' => $values, 'depth' => 0,
            'has_children' => false, 'account_id' => null, 'account_set' => null, 'is_final' => false, 'is_base' => false,
            ...$more,
        ];
    }

    //--------------------------------------------------
    protected function total(string $key, string $label, array $values, array $more = []): array
    {
        return $this->row($key, 'total', $label, $values, $more);
    }

    //--------------------------------------------------
    /** @return array<string, float> */
    protected function add(array $values, array $others, int $sign = 1): array
    {
        foreach ($others as $key => $amount) {
            $values[$key] = ($values[$key] ?? 0.0) + $sign * $amount;
        }

        return $values;
    }

    //--------------------------------------------------
    protected function isEmpty(array $values): bool
    {
        foreach ($values as $amount) {
            if (abs((float) $amount) >= self::ZERO) {
                return false;
            }
        }

        return true;
    }
}
