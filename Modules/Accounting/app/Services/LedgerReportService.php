<?php

namespace Modules\Accounting\Services;

use Generator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Repositories\Contracts\CostCenterRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\FinancialReportRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\LedgerReportRepositoryInterface;
use Modules\Accounting\Support\LedgerColumns;
use Modules\Accounting\Support\LedgerParty;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The general ledger, grouped the way the user asks or as one list, and the statement of
 * an account or a party.
 */
class LedgerReportService
{
    public const GENERAL_LEDGER = 'general-ledger';
    public const ACCOUNT_STATEMENT = 'account-statement';

    /** "none" lists every movement in one table. */
    public const GROUPINGS = ['account', 'none', 'entry', 'party', 'cost_center'];

    /** How a report opens for a user who never chose. */
    public const DEFAULT_GROUPING = [self::GENERAL_LEDGER => 'account', self::ACCOUNT_STATEMENT => 'none'];

    private const LINES_PER_PAGE = 200;

    private const GROUPS_PER_PAGE = 50;

    /** Above this many lines a page of groups loads the lines of a group when it is opened. */
    private const PAGE_LINES_LIMIT = 500;

    /** The same limit when the user asks for the lines of every group, and for a printed ledger. */
    private const ALL_LINES_LIMIT = 5000;

    /** Lines of one group, and of a printed statement. */
    private const ONE_GROUP_LINES_LIMIT = 15000;

    private const NO_RESULTS = [
        'groups' => null,
        'lines' => null,
        'pages' => null,
        'summary' => null,
        'search_result' => null,
        'lines_hidden' => false,
        'brought_forward' => null,
    ];

    //--------------------------------------------------
    public function __construct(
        protected LedgerReportRepositoryInterface $ledger,
        protected FinancialReportRepositoryInterface $accountsLedger,
        protected FinancialReportService $reports,
        protected CostCenterRepositoryInterface $costCenters,
        protected ReportPrintService $reportPrint,
        protected ReportLayoutService $layouts
    ) {}

    //--------------------------------------------------
    /**
     * The page of a report around its results: filters, columns and print templates.
     */
    public function page(string $report, array $filters): array
    {
        $entityId = ! empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $party = $filters['party'] ?? null;

        return [
            'filterOptions' => $this->reports->getFilterOptions($entityId),
            'partyTypes' => LedgerParty::types(),
            'partyName' => $party ? $this->ledger->partyName($party, $entityId) : null,
            'layout' => $this->layouts->layout($report),
            ...$this->reportPrint->forIndex(),
        ];
    }

    //--------------------------------------------------
    /**
     * What a printed report adds to its results.
     */
    public function printed(array $results, ?int $templateId): array
    {
        $filters = $results['filters'];

        return [
            ...$results,
            ...$this->reportPrint->forPrint($templateId),
            'filteredCostCenter' => is_int($filters['cost_center_id']) ? $this->costCenters->find($filters['cost_center_id']) : null,
            'filteredAccount' => ! empty($filters['account_id']) ? $this->ledger->account((int) $filters['account_id']) : null,
            'filteredParty' => ! empty($filters['party']) ? $this->ledger->partyName($filters['party'], $filters['entity_id']) : null,
        ];
    }

    //--------------------------------------------------
    /**
     * Parties of the ledger for the filter.
     *
     * @return array{results: array<int, array{id: string, text: string}>, pagination: array{more: bool}}
     */
    public function parties(?string $type, string $search, ?int $entityId, int $page): array
    {
        $perPage = 30;
        $types = LedgerParty::types();
        $parties = $this->ledger->parties(isset($types[$type]) ? $type : null, $search, $entityId, $page, $perPage);

        return [
            'results' => $parties->map(fn (array $party) => [
                'id' => $party['key'],
                'text' => $type ? $party['name'] : "{$party['name']} ({$types[$party['type']]})",
            ])->all(),
            'pagination' => ['more' => $parties->count() === $perPage],
        ];
    }

    //--------------------------------------------------
    /**
     * @param  bool  $isWhole  the printed copy: every group and, up to a limit, every line
     */
    public function generalLedger(array $input, int $page = 1, bool $isWhole = false): array
    {
        $filters = $this->filters($input, self::GENERAL_LEDGER);

        return [
            ...$this->results($filters, true, $page, $isWhole ? self::ALL_LINES_LIMIT : null),
            'columns' => $this->layouts->visibleColumns(self::GENERAL_LEDGER, $this->repeatedColumns($filters)),
            'filters' => $filters,
        ];
    }

    //--------------------------------------------------
    /**
     * Statement of an account, of a main account with everything below it, or of a party.
     *
     * @param  bool  $isWhole  the printed copy: every line up to a limit
     */
    public function statement(array $input, int $page = 1, bool $isWhole = false): array
    {
        $filters = $this->filters($input, self::ACCOUNT_STATEMENT);
        $account = $filters['account_id'] ? $this->ledger->account($filters['account_id']) : null;
        $isDebitNormal = $account
            ? $account->account_type->normalBalance() === 'debit'
            : LedgerParty::isDebitNormal(LedgerParty::type((string) $filters['party']));

        $results = $account || $filters['party']
            ? $this->results($filters, $isDebitNormal, $page, $isWhole ? self::ONE_GROUP_LINES_LIMIT : null)
            : [];

        $repeated = $this->repeatedColumns($filters);

        return [
            ...self::NO_RESULTS,
            ...$results,
            'account' => $account,
            'partyType' => LedgerParty::type((string) $filters['party']),
            'columns' => $this->layouts->visibleColumns(
                self::ACCOUNT_STATEMENT,
                $account && ! $account->is_group ? [...$repeated, 'account'] : $repeated
            ),
            'filters' => $filters,
        ];
    }

    //--------------------------------------------------
    public function exportGeneralLedger(array $input): StreamedResponse
    {
        $filters = $this->filters($input, self::GENERAL_LEDGER);

        if ($filters['group_by'] === 'none') {
            $columns = $this->layouts->visibleColumns(self::GENERAL_LEDGER, $this->repeatedColumns($filters));

            return $this->csv('general_ledger', fn () => $this->listRows($filters, true, $columns));
        }

        return $this->csv('general_ledger', fn () => $this->groupRows($this->generalLedger($input, isWhole: true)));
    }

    //--------------------------------------------------
    /**
     * Rows of an exported report in groups: the opening balance of each group, its lines and its total.
     */
    protected function groupRows(array $report): Generator
    {
        yield $this->headings($report['columns']);

        if ($report['lines_hidden']) {
            yield [__('Too many movements to list here (:count). Choose one account and a shorter period.', ['count' => number_format($report['summary']['count'])])];
        }

        foreach ($report['groups'] as $group) {
            yield $this->totalRow($report['columns'], $group['title'] . ' - ' . __('Opening Balance'), ['balance' => $group['opening']]);

            if ($group['lines_omitted']) {
                yield [__('Too many movements to list here (:count). Choose one account and a shorter period.', ['count' => number_format($group['count'])])];
            }

            foreach ($group['lines'] as $line) {
                yield $this->lineRow($report['columns'], $line);
            }

            yield $this->totalRow($report['columns'], $group['title'] . ' - ' . __('Total with Closing Balance'), [
                'debit' => $group['debit'],
                'credit' => $group['credit'],
                'balance' => $group['closing'],
            ]);
            yield [];
        }

        yield $this->totalRow($report['columns'], __('Grand Total General Ledger'), [
            'debit' => $report['summary']['debit'],
            'credit' => $report['summary']['credit'],
        ]);
    }

    //--------------------------------------------------
    public function exportStatement(array $input): StreamedResponse
    {
        $report = $this->statement([...$input, 'search' => null]);
        $name = $report['account']?->code ?? $report['partyType'] ?? '';

        return $this->csv(trim("account_statement_{$name}", '_'), function () use ($report, $input) {
            $filters = $report['filters'];

            if ($report['account']) {
                yield [__('Account:'), $report['account']->code . ' - ' . $report['account']->name];
            }
            if ($filters['party']) {
                yield [__('Party'), $this->ledger->partyName($filters['party'], $filters['entity_id'])];
            }
            yield [__('Period:'), $filters['from_date'], $filters['to_date']];
            yield [];

            if ($report['summary']) {
                $filters['search'] = trim((string) ($input['search'] ?? ''));
                yield from $filters['group_by'] === 'none'
                    ? $this->listRows($filters, $report['summary']['is_debit_normal'], $report['columns'])
                    : $this->groupRows($this->statement($input, isWhole: true));
            }
        });
    }

    //--------------------------------------------------
    /**
     * The filters of both reports with a value for each one.
     */
    protected function filters(array $input, string $report): array
    {
        $entityId = ! empty($input['entity_id']) ? (int) $input['entity_id'] : null;
        $text = fn (string $name) => is_string($input[$name] ?? null) ? trim($input[$name]) : '';
        $groupBy = $text('group_by') ?: $this->layouts->layout($report)['group_by'];
        $party = $text('party') ?: null;
        $type = $text('party_type');

        $filters = [
            'entity_id' => $entityId,
            'account_id' => ! empty($input['account_id']) ? (int) $input['account_id'] : null,
            'account_set' => $text('account_set') ?: null,
            'journal_id' => ! empty($input['journal_id']) ? (int) $input['journal_id'] : null,
            'cost_center_id' => $text('cost_center_id') === 'none' ? 'none' : ((int) ($input['cost_center_id'] ?? 0) ?: null),
            'party_type' => ! $party && isset(LedgerParty::types()[$type]) ? $type : null,
            'party' => $party,
            'from_date' => $text('from_date') ?: now()->startOfYear()->toDateString(),
            'to_date' => $text('to_date') ?: now()->toDateString(),
            'status' => $text('status') ?: JournalEntryStatus::POSTED->value,
            'search' => $text('search'),
            'group_by' => in_array($groupBy, self::GROUPINGS, true) ? $groupBy : self::DEFAULT_GROUPING[$report],
            'group' => $text('group') ?: null,
            'expand' => ! empty($input['expand']),
        ];

        // A chosen account is more precise than the set of accounts of a figure
        if ($filters['account_id']) {
            $filters['account_set'] = null;
        } elseif ($filters['account_set']) {
            $filters['account_ids'] = $this->accountsLedger->accountIdsOfSet($filters['account_set'], $entityId);
        }

        return $filters;
    }

    //--------------------------------------------------
    /**
     * Columns whose value is the same on every line, or is the title of the group.
     *
     * @return string[]
     */
    protected function repeatedColumns(array $filters): array
    {
        return array_keys(array_filter([
            'account' => $filters['group_by'] === 'account' && ! $filters['party'],
            'party' => $filters['party'] || $filters['group_by'] === 'party',
            'cost_center' => $filters['cost_center_id'] || $filters['group_by'] === 'cost_center',
        ]));
    }

    //--------------------------------------------------
    /**
     * @param  bool  $isDebitNormal  the side the balance of the whole report is read from
     * @param  int|null  $wholeLimit  the printed copy: every group and, up to this number, every line
     */
    protected function results(array $filters, bool $isDebitNormal, int $page, ?int $wholeLimit): array
    {
        return [
            ...self::NO_RESULTS,
            ...match ($filters['group_by']) {
                'account' => $this->byAccount($filters, $isDebitNormal, $wholeLimit !== null),
                'none' => $this->asOneList($filters, $isDebitNormal, $page, $wholeLimit),
                default => $this->byGroup($filters, $isDebitNormal, $page, $wholeLimit !== null),
            },
        ];
    }

    //--------------------------------------------------
    protected function byAccount(array $filters, bool $isDebitNormal, bool $isWhole): array
    {
        $group = $filters['group'];
        $data = $this->accountsLedger->getGeneralLedgerData([
            ...$filters,
            ...($group ? ['account_id' => (int) $group] : []),
            'lines_on_demand' => ! $isWhole && ! $filters['expand'],
        ]);

        $isOnly = count($data['accounts']) === 1;

        return [
            'groups' => array_map(fn (array $row) => [
                'key' => (string) $row['account']->id,
                'title' => "[{$row['account']->code}] {$row['account']->name}",
                'note' => null,
                'is_debit_normal' => $row['is_debit_normal'],
                'opening' => $row['initial_net'],
                'debit' => $row['period_debit'],
                'credit' => $row['period_credit'],
                'closing' => $row['ending_net'],
                'count' => $row['movements_count'],
                'lines' => $this->lines($row['movements'], $row['is_debit_normal']),
                'lines_omitted' => $row['lines_omitted'],
                'is_open' => $row['is_search_result'] || $group || $isOnly,
                'statement' => ['account_id' => $row['account']->id],
            ], $data['accounts']),
            'summary' => $this->summary([
                'opening' => $data['summary']['initial_debit'] - $data['summary']['initial_credit'],
                'debit' => $data['summary']['period_debit'],
                'credit' => $data['summary']['period_credit'],
                'count' => 0,
            ], $isDebitNormal),
            'search_result' => $data['search_result'],
        ];
    }

    //--------------------------------------------------
    protected function byGroup(array $filters, bool $isDebitNormal, int $page, bool $isWhole): array
    {
        $groupBy = $filters['group_by'];

        if ($filters['group']) {
            $filters[['entry' => 'entry_id', 'party' => 'party', 'cost_center' => 'cost_center_id'][$groupBy]] = $filters['group'];
        }

        $totals = $this->ledger->totals($filters);
        $isSearch = $filters['search'] !== '' && ! $filters['group'];

        if ($isSearch) {
            $found = $this->ledger->searchGroups($filters, $groupBy);
            [$groups, $movements, $pages] = [$found['groups'], $found['movements'], null];
        } else {
            $isTooLong = $isWhole && $groupBy === 'entry' && $totals['count'] > self::ALL_LINES_LIMIT;
            $perPage = $isWhole ? PHP_INT_MAX : self::GROUPS_PER_PAGE;
            $list = $isTooLong ? ['groups' => collect(), 'count' => 0] : $this->ledger->groups($filters, $groupBy, $isWhole ? 1 : $page, $perPage);

            $groups = $list['groups'];
            $movements = $this->ledger->movementsOfGroups($filters, $groupBy, $this->groupsWithLines($groups, $filters, $isWhole));
            $pages = $isWhole ? null : $this->pages($list['count'], self::GROUPS_PER_PAGE, $page);
        }

        return [
            'groups' => $groups->map(function (array $group) use ($movements, $filters, $isSearch, $groupBy) {
                $sign = $group['is_debit_normal'] ? 1 : -1;
                $lines = $movements->get($group['key'], collect());

                return [
                    ...$group,
                    'opening' => round($sign * $group['opening'], 3),
                    'closing' => round($sign * ($group['opening'] + $group['debit'] - $group['credit']), 3),
                    'lines' => $this->lines($lines, $group['is_debit_normal']),
                    'lines_omitted' => $group['count'] > 0 && $lines->isEmpty(),
                    'is_open' => $isSearch || $filters['group'],
                    'statement' => $groupBy === 'party' && $group['key'] !== LedgerParty::NONE ? ['party' => $group['key']] : null,
                ];
            })->all(),
            'pages' => $pages,
            'summary' => $this->summary($totals, $isDebitNormal),
            'search_result' => $found['totals'] ?? null,
            'lines_hidden' => $isTooLong ?? false,
        ];
    }

    //--------------------------------------------------
    /**
     * The groups whose lines come with the page: all of them when they are few, or as many as fit.
     */
    protected function groupsWithLines(Collection $groups, array $filters, bool $isWhole): Collection
    {
        $limit = match (true) {
            (bool) $filters['group'] => self::ONE_GROUP_LINES_LIMIT,
            $isWhole || $filters['expand'] => self::ALL_LINES_LIMIT,
            default => self::PAGE_LINES_LIMIT,
        };

        if ($groups->sum('count') <= $limit) {
            return $groups->where('count', '>', 0);
        }

        // A printed ledger lists the lines of every group or of none
        if ($isWhole || $filters['group'] || ! $filters['expand']) {
            return collect();
        }

        $listed = 0;

        return $groups->filter(function (array $group) use (&$listed, $limit) {
            $fits = $group['count'] > 0 && $listed + $group['count'] <= $limit;
            $listed += $fits ? $group['count'] : 0;

            return $fits;
        });
    }

    //--------------------------------------------------
    /**
     * @param  int|null  $wholeLimit  list every line up to this number instead of one page
     */
    protected function asOneList(array $filters, bool $isDebitNormal, int $page, ?int $wholeLimit = null): array
    {
        $totals = $this->ledger->totals($filters);
        $summary = $this->summary($totals, $isDebitNormal);
        $opening = $isDebitNormal ? $totals['opening'] : -$totals['opening'];
        $report = ['summary' => $summary];

        if ($filters['search'] !== '') {
            $found = $this->ledger->searchMovements($filters, $opening, $isDebitNormal);

            return [...$report, 'lines' => $this->lines($found['lines'], $isDebitNormal), 'search_result' => $found['totals']];
        }

        if ($wholeLimit && $totals['count'] > $wholeLimit) {
            return [...$report, 'lines' => collect(), 'lines_hidden' => true];
        }

        $perPage = $wholeLimit ?? self::LINES_PER_PAGE;
        $page = $wholeLimit ? 1 : max(1, min($page, (int) ceil($totals['count'] / $perPage)));
        $list = $this->ledger->movements($filters, $opening, $isDebitNormal, $page, $perPage);

        return [
            ...$report,
            'lines' => $this->lines($list['lines'], $isDebitNormal),
            'pages' => $wholeLimit ? null : $this->pages($totals['count'], $perPage, $page),
            'brought_forward' => $page > 1 ? round($list['brought_forward'], 3) : null,
        ];
    }

    //--------------------------------------------------
    protected function summary(array $totals, bool $isDebitNormal): array
    {
        $sign = $isDebitNormal ? 1 : -1;

        return [
            'opening' => round($sign * $totals['opening'], 3),
            'debit' => round($totals['debit'], 3),
            'credit' => round($totals['credit'], 3),
            'closing' => round($sign * ($totals['opening'] + $totals['debit'] - $totals['credit']), 3),
            'count' => $totals['count'],
            'is_debit_normal' => $isDebitNormal,
        ];
    }

    //--------------------------------------------------
    protected function pages(int $total, int $perPage, int $page): LengthAwarePaginator
    {
        return (new LengthAwarePaginator([], $total, $perPage, $page, ['path' => request()->url()]))->withQueryString();
    }

    //--------------------------------------------------
    protected function lines(Collection $movements, bool $isDebitNormal): Collection
    {
        return $movements->map(fn ($line) => $this->line($line, $isDebitNormal));
    }

    //--------------------------------------------------
    /**
     * One movement by the columns of the reports, with the ids its cells open.
     */
    protected function line(object $line, bool $isDebitNormal): array
    {
        $party = $line->party_type ? $this->ledger->partyKey($line) : null;

        return [
            'entry_id' => $line->journal_entry_id,
            'account_id' => $line->account_id,
            'party_key' => $party,
            'is_debit_normal' => $isDebitNormal,
            'date' => Carbon::parse($line->entry_date)->toDateString(),
            'entry' => $line->entry_number,
            'journal' => $line->journalEntry?->journal?->name,
            'account' => $line->account ? "{$line->account->code} - {$line->account->name}" : null,
            'party' => $this->ledger->partyLabel($line->partner_name),
            'cost_center' => $line->costCenter?->name,
            'description' => $line->description ?: $line->entry_narration,
            'reference' => $line->reference_number,
            'debit' => round((float) $line->debit, 3),
            'credit' => round((float) $line->credit, 3),
            'balance' => round((float) $line->running_balance, 3),
        ];
    }

    //--------------------------------------------------
    /**
     * Rows of an exported list. It has no limit: the lines are read in batches as they are written.
     */
    protected function listRows(array $filters, bool $isDebitNormal, array $columns): Generator
    {
        $totals = $this->ledger->totals($filters);
        $summary = $this->summary($totals, $isDebitNormal);
        $opening = $isDebitNormal ? $totals['opening'] : -$totals['opening'];

        yield $this->headings($columns);
        yield $this->totalRow($columns, __('Opening Balance'), ['balance' => $summary['opening']]);

        $lines = $filters['search'] !== ''
            ? $this->ledger->searchMovements($filters, $opening, $isDebitNormal)['lines']
            : $this->ledger->eachMovement($filters, $opening, $isDebitNormal);

        foreach ($lines as $line) {
            yield $this->lineRow($columns, $this->line($line, $isDebitNormal));
        }

        yield $this->totalRow($columns, __('Total with Closing Balance'), [
            'debit' => $summary['debit'],
            'credit' => $summary['credit'],
            'balance' => $summary['closing'],
        ]);
    }

    //--------------------------------------------------
    protected function headings(array $columns): array
    {
        return array_map(LedgerColumns::label(...), $columns);
    }

    //--------------------------------------------------
    protected function lineRow(array $columns, array $line): array
    {
        return array_map(fn (string $column) => LedgerColumns::isAmount($column) ? $this->amount($line[$column], $column === 'balance') : $line[$column], $columns);
    }

    //--------------------------------------------------
    /**
     * @param  array<string, float>  $amounts  column => amount; the label takes the first other column
     */
    protected function totalRow(array $columns, string $label, array $amounts): array
    {
        $labelColumn = collect($columns)->first(fn (string $column) => ! LedgerColumns::isAmount($column));

        return array_map(fn (string $column) => match (true) {
            isset($amounts[$column]) => $this->amount($amounts[$column], true),
            $column === $labelColumn => $label,
            default => '',
        }, $columns);
    }

    //--------------------------------------------------
    protected function amount(float $amount, bool $showZero): string
    {
        return $amount || $showZero ? number_format($amount, 3, '.', '') : '';
    }

    //--------------------------------------------------
    /**
     * @param  callable(): Generator  $rows
     */
    protected function csv(string $name, callable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            set_time_limit(0);
            $file = fopen('php://output', 'w');

            // Excel reads Arabic only with this mark
            fwrite($file, "\u{FEFF}");

            foreach ($rows() as $row) {
                fputcsv($file, array_map($this->withoutFormula(...), $row));
            }

            fclose($file);
        }, $name . '_' . now()->format('Y_m_d_His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-cache']);
    }

    //--------------------------------------------------
    /** Excel would run a text that starts like a formula. */
    protected function withoutFormula(?string $value): string
    {
        return preg_match('/^[=+@\t]|^-(?![\d.]+$)/', (string) $value) ? "'{$value}" : (string) $value;
    }
}
