<?php

namespace Modules\Accounting\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Modules\Accounting\Enums\AccountType;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\CostCenter;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Repositories\Concerns\QueriesLedgerLines;
use Modules\Accounting\Repositories\Contracts\FinancialReportRepositoryInterface;

class FinancialReportRepository implements FinancialReportRepositoryInterface
{
    use QueriesLedgerLines;

    /** Above this many lines the general ledger gives each account's totals without its lines. */
    private const LEDGER_LINES_LIMIT = 5000;

    /** The same limit on the page, which loads the lines of an account when it is opened. */
    private const LEDGER_PAGE_LINES_LIMIT = 500;

    /** The same limit when one account was chosen. */
    private const LEDGER_ACCOUNT_LINES_LIMIT = 15000;

    /** A search lists this many lines (or entries) at most. */
    private const SEARCH_LIMIT = 1000;

    /** Entries of the journal book read from the database at a time. */
    private const JOURNAL_BOOK_BATCH = 500;

    /**
     * Get General Ledger data with initial balances, movements, and ending balances.
     */
    public function getGeneralLedgerData(array $filters = []): array
    {
        $entityId   = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $accountId  = !empty($filters['account_id']) ? (int) $filters['account_id'] : null;
        $journalId  = !empty($filters['journal_id']) ? (int) $filters['journal_id'] : null;
        $costCenterId = !empty($filters['cost_center_id']) ? (int) $filters['cost_center_id'] : null;
        $fromDate   = $filters['from_date'] ?? now()->startOfYear()->toDateString();
        $toDate     = $filters['to_date'] ?? now()->toDateString();
        $status     = $filters['status'] ?? JournalEntryStatus::POSTED->value;

        // Base accounts query
        $accountsQuery = Account::query()
            ->with(['translations', 'parent.translations'])
            ->where('is_active', true)
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->when($accountId, fn ($q) => $q->whereIn('id', $this->accountWithChildren($accountId)))
            ->when(isset($filters['account_ids']), fn ($q) => $q->whereIn('id', $filters['account_ids']))
            ->orderBy('code');

        $accounts = $accountsQuery->get();

        // A main account lists the accounts below it like the whole ledger does
        $isOneAccount = $accountId !== null && count($this->accountWithChildren($accountId)) === 1;

        $totals        = $this->openingAndPeriodTotals($filters, $fromDate, $toDate);
        $linesCount    = (int) $totals->only($accounts->modelKeys())->sum('lines_count');
        $linesHidden   = $linesCount > match (true) {
            $isOneAccount => self::LEDGER_ACCOUNT_LINES_LIMIT,
            $filters['lines_on_demand'] ?? false => self::LEDGER_PAGE_LINES_LIMIT,
            default => self::LEDGER_LINES_LIMIT,
        };

        $search        = trim((string) ($filters['search'] ?? ''));
        $found         = $search === '' ? null : $this->searchAccounts($accounts->modelKeys(), $fromDate, $toDate, $filters);
        $namedAccounts = $search === '' ? collect() : $this->accountsMatching($search)->pluck('id')->flip();

        // The lines of every account that lists all of its lines, read together
        $listedIds = $linesHidden ? [] : $accounts->modelKeys();
        if ($found !== null) {
            $listedIds = array_filter($listedIds, fn (int $id) => $namedAccounts->has($id) && !isset($found['lines'][$id]));
        }
        $movementsByAccount = $this->movementsByAccount($listedIds, $fromDate, $toDate, $filters);

        $reportAccounts = [];
        $grandTotalInitialDebit  = 0.0;
        $grandTotalInitialCredit = 0.0;
        $grandTotalPeriodDebit   = 0.0;
        $grandTotalPeriodCredit  = 0.0;
        $grandTotalEndingDebit   = 0.0;
        $grandTotalEndingCredit  = 0.0;

        foreach ($accounts as $account) {
            $isDebitNormal = in_array($account->account_type?->value, [AccountType::ASSET->value, AccountType::EXPENSE->value]);

            // 1. Initial Balance before from_date
            $total = $totals->get($account->id);
            $initialDebit  = (float) ($total->initial_debit ?? 0);
            $initialCredit = (float) ($total->initial_credit ?? 0);
            $initialNet    = $isDebitNormal ? ($initialDebit - $initialCredit) : ($initialCredit - $initialDebit);

            // 2. Movements in [from_date, to_date]
            $movementsCount = (int) ($total->lines_count ?? 0);

            // If account has no initial balance and no movement, skip unless specifically filtered
            if (!$isOneAccount && abs($initialDebit) < 0.0001 && abs($initialCredit) < 0.0001 && $movementsCount === 0) {
                continue;
            }

            $periodDebit  = (float) ($total->debit ?? 0);
            $periodCredit = (float) ($total->credit ?? 0);

            // A search lists the lines it found; an account found by its own name keeps all its lines
            $foundLines   = $found['lines'][$account->id] ?? null;
            $isListed     = $found === null || $foundLines !== null || $namedAccounts->has($account->id);
            $linesOmitted = $linesHidden && $foundLines === null && $movementsCount > 0;

            $movements = $foundLines ?? $movementsByAccount->get($account->id, collect());

            $this->addRunningBalance($movements, $initialNet, $isDebitNormal);

            // 3. Ending Balance
            $totalDebitAll  = $initialDebit + $periodDebit;
            $totalCreditAll = $initialCredit + $periodCredit;
            $endingNet = $isDebitNormal ? ($totalDebitAll - $totalCreditAll) : ($totalCreditAll - $totalDebitAll);

            $endingDebit  = $endingNet > 0 ? $endingNet : 0.0;
            $endingCredit = $endingNet < 0 ? abs($endingNet) : 0.0;

            $grandTotalInitialDebit  += $initialDebit;
            $grandTotalInitialCredit += $initialCredit;
            $grandTotalPeriodDebit   += $periodDebit;
            $grandTotalPeriodCredit  += $periodCredit;
            $grandTotalEndingDebit   += $endingDebit;
            $grandTotalEndingCredit  += $endingCredit;

            if (!$isListed) {
                continue;
            }

            $reportAccounts[] = [
                'account'          => $account,
                'is_debit_normal'  => $isDebitNormal,
                'initial_debit'    => round($initialDebit, 3),
                'initial_credit'   => round($initialCredit, 3),
                'initial_net'      => round($initialNet, 3),
                'period_debit'     => round($periodDebit, 3),
                'period_credit'    => round($periodCredit, 3),
                'ending_debit'     => round($endingDebit, 3),
                'ending_credit'    => round($endingCredit, 3),
                'ending_net'       => round($endingNet, 3),
                'movements'        => $movements,
                'movements_count'  => $movementsCount,
                'lines_omitted'    => $linesOmitted,
                'is_search_result' => $foundLines !== null,
            ];
        }

        return [
            'accounts' => $reportAccounts,
            'search_result' => $found['totals'] ?? null,
            'summary'  => [
                'initial_debit'  => round($grandTotalInitialDebit, 3),
                'initial_credit' => round($grandTotalInitialCredit, 3),
                'period_debit'   => round($grandTotalPeriodDebit, 3),
                'period_credit'  => round($grandTotalPeriodCredit, 3),
                'ending_debit'   => round($grandTotalEndingDebit, 3),
                'ending_credit'  => round($grandTotalEndingCredit, 3),
                'is_balanced'    => abs($grandTotalPeriodDebit - $grandTotalPeriodCredit) < 0.0005,
            ],
            'filters'  => [
                'entity_id'      => $entityId,
                'account_id'     => $accountId,
                'journal_id'     => $journalId,
                'cost_center_id' => $costCenterId,
                'from_date'      => $fromDate,
                'to_date'        => $toDate,
                'status'         => $status,
                'search'         => $search,
            ],
        ];
    }

    //--------------------------------------------------

    /**
     * Debit, credit and number of lines of every account, keyed by account id.
     */
    private function accountTotals(array $filters, ?string $fromDate, ?string $beforeDate, ?string $toDate = null): Collection
    {
        return $this->ledgerLines($filters)
            ->when($fromDate, fn ($q) => $q->where('journal_entries.entry_date', '>=', $fromDate))
            ->when($toDate, fn ($q) => $q->where('journal_entries.entry_date', '<=', $toDate))
            ->when($beforeDate, fn ($q) => $q->where('journal_entries.entry_date', '<', $beforeDate))
            ->groupBy('journal_entry_lines.account_id')
            ->selectRaw('journal_entry_lines.account_id, SUM(journal_entry_lines.debit) as debit, SUM(journal_entry_lines.credit) as credit, COUNT(*) as lines_count')
            ->get()
            ->keyBy('account_id');
    }

    //--------------------------------------------------

    /**
     * Opening balance and period movement of every account, keyed by account id. Both are added up
     * in one pass, because the opening balance alone already reads most of the lines.
     */
    private function openingAndPeriodTotals(array $filters, string $fromDate, string $toDate): Collection
    {
        $before = 'journal_entries.entry_date < ?';
        $within = 'journal_entries.entry_date BETWEEN ? AND ?';
        $period = [$fromDate, $toDate];

        return $this->ledgerLines($filters)
            ->where('journal_entries.entry_date', '<=', max($fromDate, $toDate))
            ->groupBy('journal_entry_lines.account_id')
            ->select('journal_entry_lines.account_id')
            ->selectRaw("SUM(CASE WHEN {$before} THEN journal_entry_lines.debit ELSE 0 END) as initial_debit", [$fromDate])
            ->selectRaw("SUM(CASE WHEN {$before} THEN journal_entry_lines.credit ELSE 0 END) as initial_credit", [$fromDate])
            ->selectRaw("SUM(CASE WHEN {$within} THEN journal_entry_lines.debit ELSE 0 END) as debit", $period)
            ->selectRaw("SUM(CASE WHEN {$within} THEN journal_entry_lines.credit ELSE 0 END) as credit", $period)
            ->selectRaw("SUM(CASE WHEN {$within} THEN 1 ELSE 0 END) as lines_count", $period)
            ->get()
            ->keyBy('account_id');
    }

    //--------------------------------------------------

    /**
     * Every line of these accounts in the period, grouped by account.
     *
     * @param  int[]  $accountIds
     */
    private function movementsByAccount(array $accountIds, string $fromDate, string $toDate, array $filters): Collection
    {
        if (!$accountIds) {
            return collect();
        }

        return $this->applyLedgerFilters($this->movementLines(), $filters)
            ->whereIn('journal_entry_lines.account_id', $accountIds)
            ->whereBetween('journal_entries.entry_date', [$fromDate, $toDate])
            ->get()
            ->groupBy('account_id');
    }

    //--------------------------------------------------

    /**
     * Lines of these accounts found by the search box, grouped by account.
     *
     * @param  int[]  $accountIds
     */
    private function searchAccounts(array $accountIds, string $fromDate, string $toDate, array $filters): array
    {
        $found = $this->searchLedgerLines(
            ['account_ids' => $accountIds] + $filters,
            $fromDate,
            $toDate,
            'journal_entry_lines.account_id',
            fn (Builder $period, Collection $lines) => $period->whereIn('journal_entry_lines.account_id', $lines->pluck('account_id')->unique())
        );

        return [...$found, 'lines' => $found['lines']->groupBy('account_id')];
    }

    //--------------------------------------------------

    /**
     * Accounts whose code or name has every word of the search.
     */
    private function accountsMatching(string $search): Builder
    {
        return $this->whereEveryWord(DB::table('accounts')->select('accounts.id'), $search, function ($query, string $like) {
            $query->where('accounts.code', 'like', $like)
                ->orWhereIn('accounts.id', DB::table('account_translations')->select('account_id')->where('name', 'like', $like));
        });
    }

    //--------------------------------------------------

    /**
     * Get Trial Balance data (initial, period movements, ending balances).
     *
     * With the level "0" it lists the accounts one by one. Otherwise it lists the tree of
     * accounts, down to the level if there is one: each account carries the balances of everything below it,
     * and the grand total counts every amount once, at the deepest account shown.
     */
    public function getTrialBalanceData(array $filters = []): array
    {
        $entityId     = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $costCenterId = !empty($filters['cost_center_id']) ? (int) $filters['cost_center_id'] : null;
        $journalId    = !empty($filters['journal_id']) ? (int) $filters['journal_id'] : null;
        $chosenLevel  = (int) ($filters['level'] ?? 0) ?: null;
        $level        = $chosenLevel ?? ((string) ($filters['level'] ?? '') === '0' ? null : PHP_INT_MAX);
        $fromDate     = $filters['from_date'] ?? now()->startOfYear()->toDateString();
        $toDate       = $filters['to_date'] ?? now()->toDateString();
        $status       = $filters['status'] ?? JournalEntryStatus::POSTED->value;
        $hideZero     = true;
        if (isset($filters['hide_zero'])) {
            $val = (string) $filters['hide_zero'];
            if ($val === '0' || $val === 'false' || $val === 'no') {
                $hideZero = false;
            }
        }

        // Inactive accounts are not reported, but they may be the parents of accounts that are
        $accounts = Account::query()
            ->with('translations')
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->orderBy('code')
            ->get()
            ->keyBy('id');

        $totals = $this->openingAndPeriodTotals($filters, $fromDate, $toDate);

        // Amounts of each account, added to the account of the chosen level above it
        $amounts = [];

        foreach ($accounts->where('is_active', true) as $account) {
            $total = $totals->get($account->id);

            $this->addTrialBalanceAmounts($amounts, $this->accountAtLevel($account, $accounts, $level)->id, [
                'initial'       => (float) ($total->initial_debit ?? 0) - (float) ($total->initial_credit ?? 0),
                'period_debit'  => (float) ($total->debit ?? 0),
                'period_credit' => (float) ($total->credit ?? 0),
            ]);
        }

        if ($hideZero) {
            $amounts = array_filter($amounts, fn (array $sums) => abs($sums['initial']) >= 0.0001
                || abs($sums['period_debit']) >= 0.0001
                || abs($sums['period_credit']) >= 0.0001);
        }

        $summary = array_fill_keys(['initial_debit', 'initial_credit', 'period_debit', 'period_credit', 'ending_debit', 'ending_credit'], 0.0);

        foreach ($amounts as $sums) {
            foreach ($this->trialBalanceColumns($sums) as $column => $amount) {
                $summary[$column] += $amount;
            }
        }

        // The parents of the accounts shown, each with the sum of what is below it
        $rowAmounts = $amounts;

        if ($level) {
            foreach ($amounts as $accountId => $sums) {
                foreach ($this->accountAncestors($accounts[$accountId], $accounts) as $ancestor) {
                    $this->addTrialBalanceAmounts($rowAmounts, $ancestor->id, $sums);
                }
            }
        }

        $parentIds = $accounts->pluck('parent_id')->filter()->flip();
        $rows = [];

        foreach ($level ? $this->accountsInTreeOrder($accounts) : $accounts as $account) {
            if (!isset($rowAmounts[$account->id])) {
                continue;
            }

            $rows[] = [
                'account'   => $account,
                'is_parent' => $level !== null && $parentIds->has($account->id),
                'depth'     => $level ? max(0, $account->level - 1) : 0,
                ...array_map(fn (float $amount) => round($amount, 3), $this->trialBalanceColumns($rowAmounts[$account->id])),
            ];
        }

        return [
            'rows' => $rows,
            'summary' => [
                ...array_map(fn (float $amount) => round($amount, 3), $summary),
                'is_balanced' => abs($summary['ending_debit'] - $summary['ending_credit']) < 0.0005,
            ],
            'filters' => [
                'entity_id'      => $entityId,
                'cost_center_id' => $costCenterId,
                'journal_id'     => $journalId,
                'from_date'      => $fromDate,
                'to_date'        => $toDate,
                'status'         => $status,
                'hide_zero'      => $hideZero,
                'level'          => $chosenLevel,
                'is_tree'        => $level !== null,
            ],
        ];
    }

    //--------------------------------------------------

    /**
     * @param  array<int, array{initial: float, period_debit: float, period_credit: float}>  $amounts  keyed by account id
     */
    private function addTrialBalanceAmounts(array &$amounts, int $accountId, array $sums): void
    {
        foreach ($sums as $key => $amount) {
            $amounts[$accountId][$key] = ($amounts[$accountId][$key] ?? 0.0) + $amount;
        }
    }

    //--------------------------------------------------

    /**
     * The six columns of a trial balance row. A balance is on one side only, debit or credit.
     */
    private function trialBalanceColumns(array $sums): array
    {
        $ending = $sums['initial'] + $sums['period_debit'] - $sums['period_credit'];

        return [
            'initial_debit'  => max($sums['initial'], 0.0),
            'initial_credit' => max(-$sums['initial'], 0.0),
            'period_debit'   => $sums['period_debit'],
            'period_credit'  => $sums['period_credit'],
            'ending_debit'   => max($ending, 0.0),
            'ending_credit'  => max(-$ending, 0.0),
        ];
    }

    //--------------------------------------------------

    /**
     * The account itself, or the one above it at the level when it is deeper than the level.
     */
    private function accountAtLevel(Account $account, Collection $accounts, ?int $level): Account
    {
        while ($level && $account->level > $level && $accounts->has($account->parent_id)) {
            $account = $accounts[$account->parent_id];
        }

        return $account;
    }

    //--------------------------------------------------

    /** @return Account[] the accounts above this one, nearest first */
    private function accountAncestors(Account $account, Collection $accounts): array
    {
        $ancestors = [];

        while ($accounts->has($account->parent_id)) {
            $ancestors[] = $account = $accounts[$account->parent_id];
        }

        return $ancestors;
    }

    //--------------------------------------------------

    /**
     * Every account followed by the accounts under it, whatever their codes are.
     *
     * @return Account[]
     */
    private function accountsInTreeOrder(Collection $accounts): array
    {
        $children = $accounts->groupBy(fn (Account $account) => $accounts->has($account->parent_id) ? $account->parent_id : 0);
        $ordered = [];

        $visit = function (int $parentId) use (&$visit, &$ordered, $children): void {
            foreach ($children->get($parentId, []) as $account) {
                $ordered[] = $account;
                $visit($account->id);
            }
        };
        $visit(0);

        return $ordered;
    }

    //--------------------------------------------------

    /**
     * Get Cash Flow Statement data (operating, investing, financing).
     *
     * The three sections are built from the movements on the classified accounts
     * (prefixes in config('accounting.cash_flow'), matching the standard chart of
     * accounts) and then reconciled against the real movement on the cash and bank
     * accounts, so the statement always proves out to the treasury balances.
     */
    public function getCashFlowData(array $filters = []): array
    {
        $entityId = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $costCenterId = !empty($filters['cost_center_id']) ? (int) $filters['cost_center_id'] : null;
        $fromDate = $filters['from_date'] ?? now()->startOfYear()->toDateString();
        $toDate   = $filters['to_date'] ?? now()->toDateString();
        $status   = $filters['status'] ?? JournalEntryStatus::POSTED->value;
        $config   = (array) config('accounting.cash_flow', []);

        // 1. Cash and bank accounts
        $cashAccountIds = $this->cashAccountIds($entityId);

        $beginningSums = $this->sumsForAccounts($cashAccountIds, null, null, $status, $fromDate, costCenterId: $costCenterId);
        $endingSums    = $this->sumsForAccounts($cashAccountIds, null, $toDate, $status, costCenterId: $costCenterId);

        $beginningCash = round($beginningSums['debit'] - $beginningSums['credit'], 4);
        $endingCash    = round($endingSums['debit'] - $endingSums['credit'], 4);
        $actualChange  = round($endingCash - $beginningCash, 4);

        // 2. Operating: net profit for the period
        $incomeIds  = $this->accountIdsByType([AccountType::INCOME->value], $entityId);
        $expenseIds = $this->accountIdsByType([AccountType::EXPENSE->value], $entityId);

        $incomeSums  = $this->sumsForAccounts($incomeIds, $fromDate, $toDate, $status, costCenterId: $costCenterId);
        $expenseSums = $this->sumsForAccounts($expenseIds, $fromDate, $toDate, $status, costCenterId: $costCenterId);

        $netIncome = round(
            ($incomeSums['credit'] - $incomeSums['debit']) - ($expenseSums['debit'] - $expenseSums['credit']),
            4
        );

        // 3. Operating: working capital movements (cash impact, so the sign is inverted
        //    for assets and kept for liabilities)
        $receivableIds = $this->accountIdsByPrefix($config['receivable_prefixes'] ?? ['1104'], $entityId);
        $payableIds    = $this->accountIdsByPrefix($config['payable_prefixes'] ?? ['2101'], $entityId);
        $otherAssetIds = $this->accountIdsByPrefix($config['current_asset_prefixes'] ?? [], $entityId);
        $otherLiabIds  = $this->accountIdsByPrefix($config['current_liability_prefixes'] ?? [], $entityId);

        $receivableSums = $this->sumsForAccounts($receivableIds, $fromDate, $toDate, $status, costCenterId: $costCenterId);
        $payableSums    = $this->sumsForAccounts($payableIds, $fromDate, $toDate, $status, costCenterId: $costCenterId);
        $otherAssetSums = $this->sumsForAccounts($otherAssetIds, $fromDate, $toDate, $status, costCenterId: $costCenterId);
        $otherLiabSums  = $this->sumsForAccounts($otherLiabIds, $fromDate, $toDate, $status, costCenterId: $costCenterId);

        $changeAr = round(-1 * ($receivableSums['debit'] - $receivableSums['credit']), 4);
        $changeAp = round($payableSums['credit'] - $payableSums['debit'], 4);
        $otherWorkingCapital = round(
            -1 * ($otherAssetSums['debit'] - $otherAssetSums['credit'])
            + ($otherLiabSums['credit'] - $otherLiabSums['debit']),
            4
        );

        // 4. Investing and financing
        $investingIds = $this->accountIdsByPrefix($config['investing_prefixes'] ?? ['12'], $entityId);
        $financingIds = $this->accountIdsByPrefix($config['financing_prefixes'] ?? ['3'], $entityId);

        $investingSums = $this->sumsForAccounts($investingIds, $fromDate, $toDate, $status, costCenterId: $costCenterId);
        $financingSums = $this->sumsForAccounts($financingIds, $fromDate, $toDate, $status, costCenterId: $costCenterId);

        $netInvesting = round($investingSums['credit'] - $investingSums['debit'], 4);
        $netFinancing = round($financingSums['credit'] - $financingSums['debit'], 4);

        // 5. Reconciliation against the real treasury movement
        $computedChange = round($netIncome + $changeAr + $changeAp + $otherWorkingCapital + $netInvesting + $netFinancing, 4);
        $unclassified   = round($actualChange - $computedChange, 4);
        $isReconciled   = abs($unclassified) < 0.0005;

        $operatingSubtotal = round($netIncome + $changeAr + $changeAp + $otherWorkingCapital + $unclassified, 4);
        $netCashChange     = round($operatingSubtotal + $netInvesting + $netFinancing, 4);

        return [
            'operating' => [
                'net_income'            => round($netIncome, 3),
                'change_ar'             => round($changeAr, 3),
                'change_ap'             => round($changeAp, 3),
                'other_working_capital' => round($otherWorkingCapital, 3),
                'unclassified'          => round($unclassified, 3),
                'subtotal'              => round($operatingSubtotal, 3),
            ],
            'investing' => [
                'fixed_assets_change' => round($netInvesting, 3),
                'subtotal'            => round($netInvesting, 3),
            ],
            'financing' => [
                'equity_loans_change' => round($netFinancing, 3),
                'subtotal'            => round($netFinancing, 3),
            ],
            'summary' => [
                'beginning_cash'   => round($beginningCash, 3),
                'net_cash_change'  => round($netCashChange, 3),
                'ending_cash'      => round($endingCash, 3),
                'actual_change'    => round($actualChange, 3),
                'difference'       => round($unclassified, 3),
                'is_reconciled'    => $isReconciled,
                'cash_accounts'    => $cashAccountIds->count(),
            ],
            'filters' => [
                'entity_id' => $entityId,
                'from_date' => $fromDate,
                'to_date'   => $toDate,
                'status'    => $status,
            ],
        ];
    }

    //--------------------------------------------------

    /**
     * Accounts behind one figure of a report, to open them in the ledger.
     *
     * @return int[]
     */
    public function accountIdsOfSet(string $set, ?int $entityId = null): array
    {
        $config = (array) config('accounting.cash_flow', []);

        return (match ($set) {
            'asset' => $this->accountIdsByType([AccountType::ASSET->value], $entityId),
            'liability' => $this->accountIdsByType([AccountType::LIABILITY->value], $entityId),
            'income' => $this->accountIdsByType([AccountType::INCOME->value], $entityId),
            'expense' => $this->accountIdsByType([AccountType::EXPENSE->value], $entityId),
            'profit' => $this->accountIdsByType([AccountType::INCOME->value, AccountType::EXPENSE->value], $entityId),
            'cash' => $this->cashAccountIds($entityId),
            'receivable' => $this->accountIdsByPrefix($config['receivable_prefixes'] ?? ['1104'], $entityId),
            'payable' => $this->accountIdsByPrefix($config['payable_prefixes'] ?? ['2101'], $entityId),
            'investing' => $this->accountIdsByPrefix($config['investing_prefixes'] ?? ['12'], $entityId),
            'financing' => $this->accountIdsByPrefix($config['financing_prefixes'] ?? ['3'], $entityId),
            default => collect(),
        })->all();
    }

    //--------------------------------------------------

    /**
     * Cash and bank accounts, or without them any reconcilable asset account.
     */
    private function cashAccountIds(?int $entityId): Collection
    {
        $ids = $this->accountIdsByPrefix(config('accounting.cash_flow.cash_prefixes') ?? ['1101'], $entityId);

        return $ids->isNotEmpty() ? $ids : Account::query()
            ->where('is_active', true)
            ->where('account_type', AccountType::ASSET->value)
            ->where('reconcile', true)
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->pluck('id');
    }

    //--------------------------------------------------

    /**
     * Account ids whose code starts with one of the given prefixes.
     */
    public function accountIdsByPrefix(array $prefixes, ?int $entityId = null): Collection
    {
        $prefixes = array_values(array_filter((array) $prefixes));

        if (empty($prefixes)) {
            return collect();
        }

        return Account::query()
            ->where('is_active', true)
            ->where(function ($query) use ($prefixes) {
                foreach ($prefixes as $prefix) {
                    $query->orWhere('code', 'like', $prefix . '%');
                }
            })
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->pluck('id');
    }

    //--------------------------------------------------

    /**
     * Account ids for one or more account types.
     */
    public function accountIdsByType(array $types, ?int $entityId = null): Collection
    {
        return Account::query()
            ->where('is_active', true)
            ->whereIn('account_type', $types)
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->pluck('id');
    }

    //--------------------------------------------------

    /**
     * Sum debit/credit for a set of accounts inside a date window.
     *
     * @param string|null $beforeDate when given, only entries strictly before it are counted
     */
    public function sumsForAccounts(Collection $accountIds, ?string $fromDate, ?string $toDate, string $status = 'posted', ?string $beforeDate = null, ?int $costCenterId = null): array
    {
        if ($accountIds->isEmpty()) {
            return ['debit' => 0.0, 'credit' => 0.0];
        }

        $query = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
            ->whereNull('journal_entries.deleted_at')
            ->whereIn('journal_entry_lines.account_id', $accountIds->all())
            ->when($costCenterId, fn ($q) => $q->where('journal_entry_lines.cost_center_id', $costCenterId));

        if ($beforeDate) {
            $query->where('journal_entries.entry_date', '<', $beforeDate);
        }
        if ($fromDate) {
            $query->where('journal_entries.entry_date', '>=', $fromDate);
        }
        if ($toDate) {
            $query->where('journal_entries.entry_date', '<=', $toDate);
        }
        if ($status !== 'all') {
            $query->where('journal_entries.status', $status);
        }

        $result = $query->selectRaw('COALESCE(SUM(journal_entry_lines.debit), 0) as total_debit, COALESCE(SUM(journal_entry_lines.credit), 0) as total_credit')->first();

        return [
            'debit'  => (float) ($result->total_debit ?? 0),
            'credit' => (float) ($result->total_credit ?? 0),
        ];
    }

    //--------------------------------------------------

    /**
     * Journal Book (دفتر اليومية): totals of a period, per journal and for the whole
     * book. The entries are read apart, a page or a batch at a time: a year has too
     * many of them to hold in memory together.
     */
    public function getJournalBookData(array $filters = []): array
    {
        $filters  = $this->journalBookFilters($filters);
        $journals = $this->journalBookTotals($filters);

        $entriesCount = $journals->sum('entries_count');
        $totalDebit   = $journals->sum('total_debit');
        $totalCredit  = $journals->sum('total_credit');

        return [
            'journals' => $journals->all(),
            'search_result' => $filters['search'] === '' ? null : [
                'count' => $entriesCount,
                'is_truncated' => $this->journalBookMatches($filters)->count() > self::SEARCH_LIMIT,
            ],
            'summary' => [
                'entries_count' => $entriesCount,
                'lines_count' => $journals->sum('lines_count'),
                'total_debit' => round($totalDebit, 3),
                'total_credit' => round($totalCredit, 3),
                'is_balanced' => abs($totalDebit - $totalCredit) < 0.0005,
            ],
            'filters' => $filters,
        ];
    }

    //--------------------------------------------------

    /**
     * One page of the Journal Book: its entries with their lines, journal after journal.
     * The total is the entries count of getJournalBookData().
     */
    public function paginateJournalBookEntries(array $filters, int $perPage, int $total): LengthAwarePaginator
    {
        $filters = $this->journalBookFilters($filters);

        return $this->inJournalBookOrder($this->journalBookQuery($filters))
            ->with($this->journalBookLines($filters))
            ->paginate($perPage, total: $total);
    }

    //--------------------------------------------------

    /**
     * Every entry of one journal of the book with its lines, read in batches as they are used.
     */
    public function journalBookEntries(array $filters, ?int $journalId): LazyCollection
    {
        $filters = $this->journalBookFilters($filters);

        // The whole journal is put in order once, then read by id
        return LazyCollection::make(function () use ($filters, $journalId) {
            yield from $this->inJournalBookOrder($this->journalBookQuery($filters))
                ->where('journal_entries.journal_id', $journalId)
                ->pluck('journal_entries.id');
        })
            ->chunk(self::JOURNAL_BOOK_BATCH)
            ->flatMap(fn (LazyCollection $ids) => $this->inJournalBookOrder(JournalEntry::query()->whereKey($ids->all()))
                ->with($this->journalBookLines($filters))
                ->get());
    }

    //--------------------------------------------------

    private function journalBookFilters(array $filters): array
    {
        return [
            'entity_id' => !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null,
            'cost_center_id' => !empty($filters['cost_center_id']) ? (int) $filters['cost_center_id'] : null,
            'journal_id' => !empty($filters['journal_id']) ? (int) $filters['journal_id'] : null,
            'from_date' => $filters['from_date'] ?? now()->startOfMonth()->toDateString(),
            'to_date' => $filters['to_date'] ?? now()->toDateString(),
            'status' => $filters['status'] ?? JournalEntryStatus::POSTED->value,
            'search' => trim((string) ($filters['search'] ?? '')),
        ];
    }

    //--------------------------------------------------

    /**
     * Entries of the book. With a cost center filter: those with a line of it.
     */
    private function journalBookQuery(array $filters): EloquentBuilder
    {
        return JournalEntry::query()
            ->when($filters['search'] !== '', fn ($q) => $q->whereIn('journal_entries.id', $this->journalBookMatches($filters)->take(self::SEARCH_LIMIT)))
            ->when($filters['cost_center_id'], fn ($q, $id) => $q->whereHas('lines', fn ($l) => $l->where('cost_center_id', $id)))
            ->when($filters['entity_id'], fn ($q, $id) => $q->where('journal_entries.entity_id', $id))
            ->when($filters['journal_id'], fn ($q, $id) => $q->where('journal_entries.journal_id', $id))
            ->whereBetween('journal_entries.entry_date', [$filters['from_date'], $filters['to_date']])
            ->when($filters['status'] !== 'all', fn ($q) => $q->where('journal_entries.status', $filters['status']));
    }

    //--------------------------------------------------

    /**
     * Ids of the entries the search box found, looked up once per request.
     */
    private function journalBookMatches(array $filters): Collection
    {
        return once(fn () => $this->searchEntries($filters['from_date'], $filters['to_date'], $filters));
    }

    //--------------------------------------------------

    /**
     * Entries, lines, debit and credit of each journal. With a cost center filter the
     * totals are those of its lines.
     */
    private function journalBookTotals(array $filters): Collection
    {
        $totals = $this->journalBookQuery($filters)
            ->join('journal_entry_lines', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
            ->when($filters['cost_center_id'], fn ($q, $id) => $q->where('journal_entry_lines.cost_center_id', $id))
            ->groupBy('journal_entries.journal_id')
            ->orderBy('journal_entries.journal_id')
            ->selectRaw('journal_entries.journal_id, COUNT(DISTINCT journal_entries.id) as entries_count, COUNT(*) as lines_count')
            ->selectRaw('SUM(journal_entry_lines.debit) as total_debit, SUM(journal_entry_lines.credit) as total_credit')
            ->toBase()
            ->get();

        $journals = Journal::query()->with('translations')->findMany($totals->pluck('journal_id')->filter())->keyBy('id');

        return $totals->map(function ($row) use ($journals) {
            $journal = $journals->get($row->journal_id);

            return [
                'id' => $row->journal_id === null ? null : (int) $row->journal_id,
                'name' => $journal?->translate(app()->getLocale())?->name ?? $journal?->code ?? __('No journal'),
                'entries_count' => (int) $row->entries_count,
                'lines_count' => (int) $row->lines_count,
                'total_debit' => round((float) $row->total_debit, 3),
                'total_credit' => round((float) $row->total_credit, 3),
            ];
        });
    }

    //--------------------------------------------------

    private function inJournalBookOrder(EloquentBuilder $entries): EloquentBuilder
    {
        return $entries
            ->orderBy('journal_entries.journal_id')
            ->orderBy('journal_entries.entry_date')
            ->orderBy('journal_entries.entry_number')
            ->orderBy('journal_entries.id');
    }

    //--------------------------------------------------

    /**
     * What to load with the entries. With a cost center filter an entry shows its lines only.
     */
    private function journalBookLines(array $filters): array
    {
        return [
            'lines' => fn ($lines) => $lines->when($filters['cost_center_id'], fn ($q, $id) => $q->where('cost_center_id', $id)),
            'lines.account.translations',
            'lines.costCenter.translations',
        ];
    }

    //--------------------------------------------------

    /**
     * Ids of the entries with a line found by the search box, one more than the limit at most.
     */
    private function searchEntries(string $fromDate, string $toDate, array $filters): Collection
    {
        $lines = $this->ledgerLines($filters)
            ->when(!empty($filters['entity_id']), fn ($q) => $q->where('journal_entries.entity_id', (int) $filters['entity_id']))
            ->whereBetween('journal_entries.entry_date', [$fromDate, $toDate]);

        return $this->whereEveryWord($lines, $filters['search'], function (Builder $query, string $like, string $word) {
            $this->matchLine($query, $like, $word);
            $query->orWhereIn('journal_entry_lines.account_id', $this->accountsMatching($word));
        })
            ->groupBy('journal_entries.id', 'journal_entries.entry_date')
            ->orderBy('journal_entries.entry_date')
            ->orderBy('journal_entries.id')
            ->limit(self::SEARCH_LIMIT + 1)
            ->pluck('journal_entries.id');
    }

    //--------------------------------------------------

    /**
     * Get Cost Center Performance Report data (revenues, expenses, net profit per center).
     */
    public function getCostCenterReportData(array $filters = []): array
    {
        $entityId     = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $costCenterId = !empty($filters['cost_center_id']) ? (int) $filters['cost_center_id'] : null;
        $fromDate     = $filters['from_date'] ?? now()->startOfYear()->toDateString();
        $toDate       = $filters['to_date'] ?? now()->toDateString();
        $status       = $filters['status'] ?? JournalEntryStatus::POSTED->value;
        $hideZero     = true;
        if (isset($filters['hide_zero'])) {
            $val = (string) $filters['hide_zero'];
            if ($val === '0' || $val === 'false' || $val === 'no') {
                $hideZero = false;
            }
        }

        // Query Cost Centers
        $costCentersQuery = CostCenter::query()
            ->with('translations')
            ->where('status', 'active')
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->when($costCenterId, fn ($q) => $q->where('id', $costCenterId))
            ->orderBy('code');

        $costCenters = $costCentersQuery->get();

        // Query aggregations grouped by cost_center_id and account_type
        $movementsQuery = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
->whereNull('journal_entries.deleted_at')
            ->join('accounts', 'journal_entry_lines.account_id', '=', 'accounts.id')
            ->whereBetween('journal_entries.entry_date', [$fromDate, $toDate])
            // Closing entries empty the revenue and expense accounts of a closed year; they are not activity.
            ->where('journal_entries.entry_type', '!=', JournalEntryType::CLOSING->value)
            ->whereIn('accounts.account_type', [AccountType::INCOME->value, AccountType::EXPENSE->value])
            ->when($entityId, fn ($q) => $q->where('accounts.entity_id', $entityId))
            ->when($costCenterId, fn ($q) => $q->where('journal_entry_lines.cost_center_id', $costCenterId))
            ->groupBy('journal_entry_lines.cost_center_id', 'accounts.account_type')
            ->select(
                'journal_entry_lines.cost_center_id',
                'accounts.account_type',
                DB::raw('COALESCE(SUM(journal_entry_lines.debit), 0) as deb'),
                DB::raw('COALESCE(SUM(journal_entry_lines.credit), 0) as crd')
            );

        if ($status !== 'all') {
            $movementsQuery->where('journal_entries.status', $status);
        }

        $movements = $movementsQuery->get();

        // Organize map: [cost_center_id => ['income' => net, 'expense' => net]]
        $map = [];
        foreach ($movements as $m) {
            $cid = $m->cost_center_id ?? 0;
            if (!isset($map[$cid])) {
                $map[$cid] = ['income' => 0.0, 'expense' => 0.0];
            }
            if ($m->account_type === AccountType::INCOME->value) {
                $map[$cid]['income'] += ((float) $m->crd - (float) $m->deb);
            } else {
                $map[$cid]['expense'] += ((float) $m->deb - (float) $m->crd);
            }
        }

        $rows = [];
        $totalRevenues = 0.0;
        $totalExpenses = 0.0;

        foreach ($costCenters as $cc) {
            $data = $map[$cc->id] ?? ['income' => 0.0, 'expense' => 0.0];
            $rev = round($data['income'], 3);
            $exp = round($data['expense'], 3);
            $net = round($rev - $exp, 3);

            if ($hideZero && abs($rev) < 0.0001 && abs($exp) < 0.0001) {
                continue;
            }

            $rows[] = [
                'cost_center'    => $cc,
                'revenues'       => $rev,
                'expenses'       => $exp,
                'net_profit'     => $net,
                'profit_margin'  => $rev > 0 ? round(($net / $rev) * 100, 2) : 0.0,
            ];

            $totalRevenues += $rev;
            $totalExpenses += $exp;
        }

        // Check if there are unassigned movements (cost_center_id = null)
        if (isset($map[0])) {
            $unassignedRev = round($map[0]['income'], 3);
            $unassignedExp = round($map[0]['expense'], 3);
            $unassignedNet = round($unassignedRev - $unassignedExp, 3);

            if (!$hideZero || abs($unassignedRev) > 0.0001 || abs($unassignedExp) > 0.0001) {
                $rows[] = [
                    'cost_center'    => null,
                    'revenues'       => $unassignedRev,
                    'expenses'       => $unassignedExp,
                    'net_profit'     => $unassignedNet,
                    'profit_margin'  => $unassignedRev > 0 ? round(($unassignedNet / $unassignedRev) * 100, 2) : 0.0,
                ];
                $totalRevenues += $unassignedRev;
                $totalExpenses += $unassignedExp;
            }
        }

        $totalNetProfit = round($totalRevenues - $totalExpenses, 3);
        $totalMargin = $totalRevenues > 0 ? round(($totalNetProfit / $totalRevenues) * 100, 2) : 0.0;

        return [
            'rows'    => $rows,
            'summary' => [
                'total_revenues' => round($totalRevenues, 3),
                'total_expenses' => round($totalExpenses, 3),
                'net_profit'     => $totalNetProfit,
                'profit_margin'  => $totalMargin,
            ],
            'filters' => [
                'entity_id'      => $entityId,
                'cost_center_id' => $costCenterId,
                'from_date'      => $fromDate,
                'to_date'        => $toDate,
                'status'         => $status,
                'hide_zero'      => $hideZero,
            ],
        ];
    }
}
