<?php

namespace Modules\Accounting\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\AccountType;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\CostCenter;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\JournalEntryLine;
use Modules\Accounting\Repositories\Contracts\FinancialReportRepositoryInterface;

class FinancialReportRepository implements FinancialReportRepositoryInterface
{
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
            ->when($accountId, fn ($q) => $q->where('id', $accountId))
            ->orderBy('code');

        $accounts = $accountsQuery->get();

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
            $initial = $this->getAccountInitialBalance($account->id, $fromDate, $filters);
            $initialDebit  = (float) $initial['debit'];
            $initialCredit = (float) $initial['credit'];
            $initialNet    = $isDebitNormal ? ($initialDebit - $initialCredit) : ($initialCredit - $initialDebit);

            // 2. Movements in [from_date, to_date]
            $movements = $this->getAccountMovements($account->id, $fromDate, $toDate, $filters);

            // If account has no initial balance and no movement, skip unless specifically filtered
            if (!$accountId && abs($initialDebit) < 0.0001 && abs($initialCredit) < 0.0001 && $movements->isEmpty()) {
                continue;
            }

            // Calculate running balance for each movement line
            $runningBalance = $initialNet;
            $periodDebit  = 0.0;
            $periodCredit = 0.0;

            $enrichedMovements = $movements->map(function ($line) use (&$runningBalance, &$periodDebit, &$periodCredit, $isDebitNormal) {
                $debit  = (float) $line->debit;
                $credit = (float) $line->credit;

                $periodDebit  += $debit;
                $periodCredit += $credit;

                if ($isDebitNormal) {
                    $runningBalance += ($debit - $credit);
                } else {
                    $runningBalance += ($credit - $debit);
                }

                $line->running_balance = round($runningBalance, 4);
                return $line;
            });

            // 3. Ending Balance
            $totalDebitAll  = $initialDebit + $periodDebit;
            $totalCreditAll = $initialCredit + $periodCredit;
            $endingNet = $isDebitNormal ? ($totalDebitAll - $totalCreditAll) : ($totalCreditAll - $totalDebitAll);

            $endingDebit  = $endingNet > 0 ? $endingNet : 0.0;
            $endingCredit = $endingNet < 0 ? abs($endingNet) : 0.0;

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
                'movements'        => $enrichedMovements,
                'movements_count'  => $enrichedMovements->count(),
            ];

            $grandTotalInitialDebit  += $initialDebit;
            $grandTotalInitialCredit += $initialCredit;
            $grandTotalPeriodDebit   += $periodDebit;
            $grandTotalPeriodCredit  += $periodCredit;
            $grandTotalEndingDebit   += $endingDebit;
            $grandTotalEndingCredit  += $endingCredit;
        }

        return [
            'accounts' => $reportAccounts,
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
            ],
        ];
    }

    //--------------------------------------------------

    /**
     * Get initial balance for an account before a specific date.
     */
    public function getAccountInitialBalance(int $accountId, string $fromDate, array $filters = []): array
    {
        $status = $filters['status'] ?? JournalEntryStatus::POSTED->value;
        $journalId = !empty($filters['journal_id']) ? (int) $filters['journal_id'] : null;
        $costCenterId = !empty($filters['cost_center_id']) ? (int) $filters['cost_center_id'] : null;

        $query = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
->whereNull('journal_entries.deleted_at')
            ->where('journal_entry_lines.account_id', $accountId)
            ->where('journal_entries.entry_date', '<', $fromDate);

        if ($status !== 'all') {
            $query->where('journal_entries.status', $status);
        }

        if ($journalId) {
            $query->where('journal_entries.journal_id', $journalId);
        }

        if ($costCenterId) {
            $query->where('journal_entry_lines.cost_center_id', $costCenterId);
        }

        $result = $query->selectRaw('COALESCE(SUM(journal_entry_lines.debit), 0) as total_debit, COALESCE(SUM(journal_entry_lines.credit), 0) as total_credit')->first();

        return [
            'debit'  => (float) ($result->total_debit ?? 0),
            'credit' => (float) ($result->total_credit ?? 0),
        ];
    }

    //--------------------------------------------------

    /**
     * Get movement lines for an account within a date range.
     */
    public function getAccountMovements(int $accountId, string $fromDate, string $toDate, array $filters = []): Collection
    {
        $status = $filters['status'] ?? JournalEntryStatus::POSTED->value;
        $journalId = !empty($filters['journal_id']) ? (int) $filters['journal_id'] : null;
        $costCenterId = !empty($filters['cost_center_id']) ? (int) $filters['cost_center_id'] : null;

        return JournalEntryLine::query()
            ->with([
                'journalEntry.journal.translations',
                'costCenter.translations',
            ])
            ->whereHas('journalEntry', function ($q) use ($fromDate, $toDate, $status, $journalId) {
                $q->whereBetween('entry_date', [$fromDate, $toDate]);
                if ($status !== 'all') {
                    $q->where('status', $status);
                }
                if ($journalId) {
                    $q->where('journal_id', $journalId);
                }
            })
            ->where('account_id', $accountId)
            ->when($costCenterId, fn ($q) => $q->where('cost_center_id', $costCenterId))
            ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
            ->whereNull('journal_entries.deleted_at')
            ->select([
                'journal_entry_lines.*',
                'journal_entries.entry_date as entry_date',
                'journal_entries.entry_number as entry_number',
                'journal_entries.reference as reference_number',
                'journal_entries.narration as entry_narration',
                'journal_entry_lines.description as line_description',
            ])
            ->orderBy('journal_entries.entry_date', 'asc')
            ->orderBy('journal_entries.id', 'asc')
            ->orderBy('journal_entry_lines.line_order', 'asc')
            ->get();
    }

    //--------------------------------------------------

    /**
     * Get list of accounts eligible for report filtering.
     */
    public function getReportAccounts(?int $entityId = null): Collection
    {
        return Account::query()
            ->with('translations')
            ->where('is_active', true)
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->orderBy('code')
            ->get();
    }

    //--------------------------------------------------

    /**
     * Get Trial Balance data (initial, period movements, ending balances).
     */
    public function getTrialBalanceData(array $filters = []): array
    {
        $entityId     = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $costCenterId = !empty($filters['cost_center_id']) ? (int) $filters['cost_center_id'] : null;
        $journalId    = !empty($filters['journal_id']) ? (int) $filters['journal_id'] : null;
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

        $accounts = Account::query()
            ->with(['translations', 'parent.translations'])
            ->where('is_active', true)
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->orderBy('code')
            ->get();

        $rows = [];
        $totalInitialDebit  = 0.0;
        $totalInitialCredit = 0.0;
        $totalPeriodDebit   = 0.0;
        $totalPeriodCredit  = 0.0;
        $totalEndingDebit   = 0.0;
        $totalEndingCredit  = 0.0;

        // Fetch all period movements aggregated per account in one query for maximum performance
        $periodMovementsQuery = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
->whereNull('journal_entries.deleted_at')
            ->whereBetween('journal_entries.entry_date', [$fromDate, $toDate])
            ->groupBy('journal_entry_lines.account_id')
            ->select(
                'journal_entry_lines.account_id',
                DB::raw('COALESCE(SUM(journal_entry_lines.debit), 0) as period_debit'),
                DB::raw('COALESCE(SUM(journal_entry_lines.credit), 0) as period_credit')
            );

        if ($status !== 'all') {
            $periodMovementsQuery->where('journal_entries.status', $status);
        }
        if ($journalId) {
            $periodMovementsQuery->where('journal_entries.journal_id', $journalId);
        }
        if ($costCenterId) {
            $periodMovementsQuery->where('journal_entry_lines.cost_center_id', $costCenterId);
        }

        $periodMovementsMap = $periodMovementsQuery->get()->keyBy('account_id');

        foreach ($accounts as $account) {
            // 1. Initial balances before fromDate
            $initial = $this->getAccountInitialBalance($account->id, $fromDate, $filters);
            $rawInitDebit  = (float) $initial['debit'];
            $rawInitCredit = (float) $initial['credit'];
            $initNet = $rawInitDebit - $rawInitCredit;

            $initDebit  = $initNet > 0 ? $initNet : 0.0;
            $initCredit = $initNet < 0 ? abs($initNet) : 0.0;

            // 2. Period movement
            $period = $periodMovementsMap->get($account->id);
            $periodDebit  = $period ? (float) $period->period_debit : 0.0;
            $periodCredit = $period ? (float) $period->period_credit : 0.0;

            // 3. Ending balance
            $totalDebitCumulative  = $rawInitDebit + $periodDebit;
            $totalCreditCumulative = $rawInitCredit + $periodCredit;
            $endingNet = $totalDebitCumulative - $totalCreditCumulative;

            $endingDebit  = $endingNet > 0 ? $endingNet : 0.0;
            $endingCredit = $endingNet < 0 ? abs($endingNet) : 0.0;

            // Skip zero balance accounts if option is enabled
            if ($hideZero && abs($initDebit) < 0.0001 && abs($initCredit) < 0.0001 && abs($periodDebit) < 0.0001 && abs($periodCredit) < 0.0001) {
                continue;
            }

            $rows[] = [
                'account'        => $account,
                'initial_debit'  => round($initDebit, 3),
                'initial_credit' => round($initCredit, 3),
                'period_debit'   => round($periodDebit, 3),
                'period_credit'  => round($periodCredit, 3),
                'ending_debit'   => round($endingDebit, 3),
                'ending_credit'  => round($endingCredit, 3),
            ];

            $totalInitialDebit  += $initDebit;
            $totalInitialCredit += $initCredit;
            $totalPeriodDebit   += $periodDebit;
            $totalPeriodCredit  += $periodCredit;
            $totalEndingDebit   += $endingDebit;
            $totalEndingCredit  += $endingCredit;
        }

        return [
            'rows' => $rows,
            'summary' => [
                'initial_debit'  => round($totalInitialDebit, 3),
                'initial_credit' => round($totalInitialCredit, 3),
                'period_debit'   => round($totalPeriodDebit, 3),
                'period_credit'  => round($totalPeriodCredit, 3),
                'ending_debit'   => round($totalEndingDebit, 3),
                'ending_credit'  => round($totalEndingCredit, 3),
                'is_balanced'    => abs($totalEndingDebit - $totalEndingCredit) < 0.0005,
            ],
            'filters' => [
                'entity_id'      => $entityId,
                'cost_center_id' => $costCenterId,
                'journal_id'     => $journalId,
                'from_date'      => $fromDate,
                'to_date'        => $toDate,
                'status'         => $status,
                'hide_zero'      => $hideZero,
            ],
        ];
    }

    //--------------------------------------------------

    /**
     * Get Income Statement (P&L) data (revenues, expenses, gross & net profit).
     */
    public function getIncomeStatementData(array $filters = []): array
    {
        $entityId     = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $costCenterId = !empty($filters['cost_center_id']) ? (int) $filters['cost_center_id'] : null;
        $journalId    = !empty($filters['journal_id']) ? (int) $filters['journal_id'] : null;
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

        // Fetch income and expense accounts
        $accounts = Account::query()
            ->with(['translations', 'parent.translations'])
            ->where('is_active', true)
            ->whereIn('account_type', [AccountType::INCOME->value, AccountType::EXPENSE->value])
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->orderBy('code')
            ->get();

        // Aggregate period movements per account
        $movementsQuery = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
->whereNull('journal_entries.deleted_at')
            ->whereBetween('journal_entries.entry_date', [$fromDate, $toDate])
            ->groupBy('journal_entry_lines.account_id')
            ->select(
                'journal_entry_lines.account_id',
                DB::raw('COALESCE(SUM(journal_entry_lines.debit), 0) as period_debit'),
                DB::raw('COALESCE(SUM(journal_entry_lines.credit), 0) as period_credit')
            );

        if ($status !== 'all') {
            $movementsQuery->where('journal_entries.status', $status);
        }
        if ($journalId) {
            $movementsQuery->where('journal_entries.journal_id', $journalId);
        }
        if ($costCenterId) {
            $movementsQuery->where('journal_entry_lines.cost_center_id', $costCenterId);
        }

        $movementsMap = $movementsQuery->get()->keyBy('account_id');

        $revenues = [];
        $expenses = [];
        $totalRevenues = 0.0;
        $totalExpenses = 0.0;

        foreach ($accounts as $account) {
            $mov = $movementsMap->get($account->id);
            $debit  = $mov ? (float) $mov->period_debit : 0.0;
            $credit = $mov ? (float) $mov->period_credit : 0.0;

            if ($account->account_type === AccountType::INCOME) {
                // Income normal balance is Credit
                $amount = $credit - $debit;
                if ($hideZero && abs($amount) < 0.0001 && abs($debit) < 0.0001 && abs($credit) < 0.0001) {
                    continue;
                }
                $revenues[] = [
                    'account' => $account,
                    'debit'   => round($debit, 3),
                    'credit'  => round($credit, 3),
                    'amount'  => round($amount, 3),
                ];
                $totalRevenues += $amount;
            } else {
                // Expense normal balance is Debit
                $amount = $debit - $credit;
                if ($hideZero && abs($amount) < 0.0001 && abs($debit) < 0.0001 && abs($credit) < 0.0001) {
                    continue;
                }
                $expenses[] = [
                    'account' => $account,
                    'debit'   => round($debit, 3),
                    'credit'  => round($credit, 3),
                    'amount'  => round($amount, 3),
                ];
                $totalExpenses += $amount;
            }
        }

        // Calculate percentages
        foreach ($revenues as &$item) {
            $item['percentage'] = $totalRevenues > 0 ? round(($item['amount'] / $totalRevenues) * 100, 2) : 0.0;
        }
        unset($item);

        foreach ($expenses as &$item) {
            $item['percentage'] = $totalRevenues > 0 ? round(($item['amount'] / $totalRevenues) * 100, 2) : 0.0;
        }
        unset($item);

        $netProfit = $totalRevenues - $totalExpenses;
        $profitMargin = $totalRevenues > 0 ? round(($netProfit / $totalRevenues) * 100, 2) : 0.0;

        return [
            'revenues' => $revenues,
            'expenses' => $expenses,
            'summary'  => [
                'total_revenues' => round($totalRevenues, 3),
                'total_expenses' => round($totalExpenses, 3),
                'net_profit'     => round($netProfit, 3),
                'is_profitable'  => $netProfit >= 0,
                'profit_margin'  => $profitMargin,
            ],
            'filters'  => [
                'entity_id'      => $entityId,
                'cost_center_id' => $costCenterId,
                'journal_id'     => $journalId,
                'from_date'      => $fromDate,
                'to_date'        => $toDate,
                'status'         => $status,
                'hide_zero'      => $hideZero,
            ],
        ];
    }

    //--------------------------------------------------

    /**
     * Get Balance Sheet data (assets, liabilities, equity, balance check).
     */
    public function getBalanceSheetData(array $filters = []): array
    {
        $entityId     = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $costCenterId = !empty($filters['cost_center_id']) ? (int) $filters['cost_center_id'] : null;
        $toDate       = $filters['to_date'] ?? now()->toDateString();
        $status       = $filters['status'] ?? JournalEntryStatus::POSTED->value;
        $hideZero     = true;
        if (isset($filters['hide_zero'])) {
            $val = (string) $filters['hide_zero'];
            if ($val === '0' || $val === 'false' || $val === 'no') {
                $hideZero = false;
            }
        }

        // 1. Balance sheet accounts (Asset, Liability, Equity)
        $accounts = Account::query()
            ->with(['translations', 'parent.translations'])
            ->where('is_active', true)
            ->whereIn('account_type', [
                AccountType::ASSET->value,
                AccountType::LIABILITY->value,
                AccountType::EQUITY->value,
            ])
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->orderBy('code')
            ->get();

        // 2. Cumulative movements per account up to $toDate
        $movementsQuery = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
->whereNull('journal_entries.deleted_at')
            ->where('journal_entries.entry_date', '<=', $toDate)
            ->groupBy('journal_entry_lines.account_id')
            ->select(
                'journal_entry_lines.account_id',
                DB::raw('COALESCE(SUM(journal_entry_lines.debit), 0) as cum_debit'),
                DB::raw('COALESCE(SUM(journal_entry_lines.credit), 0) as cum_credit')
            );

        if ($status !== 'all') {
            $movementsQuery->where('journal_entries.status', $status);
        }
        if ($costCenterId) {
            $movementsQuery->where('journal_entry_lines.cost_center_id', $costCenterId);
        }

        $movementsMap = $movementsQuery->get()->keyBy('account_id');

        $assets = [];
        $liabilities = [];
        $equity = [];
        $totalAssets = 0.0;
        $totalLiabilities = 0.0;
        $totalEquityAccounts = 0.0;

        foreach ($accounts as $account) {
            $mov = $movementsMap->get($account->id);
            $debit  = $mov ? (float) $mov->cum_debit : 0.0;
            $credit = $mov ? (float) $mov->cum_credit : 0.0;

            if ($account->account_type === AccountType::ASSET) {
                // Assets: normal balance is Debit
                $balance = $debit - $credit;
                if ($hideZero && abs($balance) < 0.0001 && abs($debit) < 0.0001 && abs($credit) < 0.0001) {
                    continue;
                }
                $assets[] = [
                    'account' => $account,
                    'debit'   => round($debit, 3),
                    'credit'  => round($credit, 3),
                    'balance' => round($balance, 3),
                ];
                $totalAssets += $balance;
            } elseif ($account->account_type === AccountType::LIABILITY) {
                // Liabilities: normal balance is Credit
                $balance = $credit - $debit;
                if ($hideZero && abs($balance) < 0.0001 && abs($debit) < 0.0001 && abs($credit) < 0.0001) {
                    continue;
                }
                $liabilities[] = [
                    'account' => $account,
                    'debit'   => round($debit, 3),
                    'credit'  => round($credit, 3),
                    'balance' => round($balance, 3),
                ];
                $totalLiabilities += $balance;
            } else {
                // Equity: normal balance is Credit
                $balance = $credit - $debit;
                if ($hideZero && abs($balance) < 0.0001 && abs($debit) < 0.0001 && abs($credit) < 0.0001) {
                    continue;
                }
                $equity[] = [
                    'account' => $account,
                    'debit'   => round($debit, 3),
                    'credit'  => round($credit, 3),
                    'balance' => round($balance, 3),
                ];
                $totalEquityAccounts += $balance;
            }
        }

        // 3. Current period net profit/loss up to $toDate (Revenue - Expenses)
        $plMovements = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
->whereNull('journal_entries.deleted_at')
            ->join('accounts', 'journal_entry_lines.account_id', '=', 'accounts.id')
            ->where('journal_entries.entry_date', '<=', $toDate)
            ->whereIn('accounts.account_type', [AccountType::INCOME->value, AccountType::EXPENSE->value])
            ->when($entityId, fn ($q) => $q->where('accounts.entity_id', $entityId))
            ->when($status !== 'all', fn ($q) => $q->where('journal_entries.status', $status))
            ->when($costCenterId, fn ($q) => $q->where('journal_entry_lines.cost_center_id', $costCenterId))
            ->select(
                'accounts.account_type',
                DB::raw('COALESCE(SUM(journal_entry_lines.debit), 0) as total_debit'),
                DB::raw('COALESCE(SUM(journal_entry_lines.credit), 0) as total_credit')
            )
            ->groupBy('accounts.account_type')
            ->get()
            ->keyBy('account_type');

        $incomeMov  = $plMovements->get(AccountType::INCOME->value);
        $expenseMov = $plMovements->get(AccountType::EXPENSE->value);

        $totalIncome   = $incomeMov ? ((float) $incomeMov->total_credit - (float) $incomeMov->total_debit) : 0.0;
        $totalExpense  = $expenseMov ? ((float) $expenseMov->total_debit - (float) $expenseMov->total_credit) : 0.0;
        $currentPeriodProfit = round($totalIncome - $totalExpense, 3);

        // Total Equity including current period profit
        $totalEquity = round($totalEquityAccounts + $currentPeriodProfit, 3);
        $totalLiabilitiesEquity = round($totalLiabilities + $totalEquity, 3);
        $diff = round($totalAssets - $totalLiabilitiesEquity, 3);
        $isBalanced = abs($diff) < 0.0005;

        // Calculate percentages of total assets
        foreach ($assets as &$item) {
            $item['percentage'] = $totalAssets > 0 ? round(($item['balance'] / $totalAssets) * 100, 2) : 0.0;
        }
        unset($item);

        foreach ($liabilities as &$item) {
            $item['percentage'] = $totalAssets > 0 ? round(($item['balance'] / $totalAssets) * 100, 2) : 0.0;
        }
        unset($item);

        foreach ($equity as &$item) {
            $item['percentage'] = $totalAssets > 0 ? round(($item['balance'] / $totalAssets) * 100, 2) : 0.0;
        }
        unset($item);

        return [
            'assets'      => $assets,
            'liabilities' => $liabilities,
            'equity'      => $equity,
            'summary'     => [
                'total_assets'              => round($totalAssets, 3),
                'total_liabilities'         => round($totalLiabilities, 3),
                'total_equity_accounts'     => round($totalEquityAccounts, 3),
                'current_period_profit'     => $currentPeriodProfit,
                'total_equity'              => $totalEquity,
                'total_liabilities_equity'  => $totalLiabilitiesEquity,
                'difference'                => $diff,
                'is_balanced'               => $isBalanced,
            ],
            'filters'     => [
                'entity_id'      => $entityId,
                'cost_center_id' => $costCenterId,
                'to_date'        => $toDate,
                'status'         => $status,
                'hide_zero'      => $hideZero,
            ],
        ];
    }

    //--------------------------------------------------

    /**
     * Get detailed Account Statement data for a specific account.
     */
    public function getAccountStatementData(array $filters = []): array
    {
        $entityId     = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $accountId    = !empty($filters['account_id']) ? (int) $filters['account_id'] : null;
        $costCenterId = !empty($filters['cost_center_id']) ? (int) $filters['cost_center_id'] : null;
        $journalId    = !empty($filters['journal_id']) ? (int) $filters['journal_id'] : null;
        $fromDate     = $filters['from_date'] ?? now()->startOfYear()->toDateString();
        $toDate       = $filters['to_date'] ?? now()->toDateString();
        $status       = $filters['status'] ?? JournalEntryStatus::POSTED->value;

        // Find selected account or fallback to first active postable account
        $account = null;
        if ($accountId) {
            $account = Account::with(['translations', 'parent.translations'])->find($accountId);
        }
        if (!$account) {
            $account = Account::with(['translations', 'parent.translations'])
                ->where('is_active', true)
                ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
                ->orderBy('code')
                ->first();
        }

        if (!$account) {
            return [
                'account'   => null,
                'lines'     => [],
                'summary'   => [
                    'initial_balance' => 0.0,
                    'total_debit'     => 0.0,
                    'total_credit'    => 0.0,
                    'net_movement'    => 0.0,
                    'ending_balance'  => 0.0,
                ],
                'filters'   => [
                    'entity_id'      => $entityId,
                    'account_id'     => null,
                    'cost_center_id' => $costCenterId,
                    'journal_id'     => $journalId,
                    'from_date'      => $fromDate,
                    'to_date'        => $toDate,
                    'status'         => $status,
                ],
            ];
        }

        $isDebitNormal = $account->account_type->normalBalance() === 'debit';

        // 1. Initial Balance before fromDate
        $initial = $this->getAccountInitialBalance($account->id, $fromDate, $filters);
        $initDebit  = (float) $initial['debit'];
        $initCredit = (float) $initial['credit'];
        $initialBalance = $isDebitNormal ? ($initDebit - $initCredit) : ($initCredit - $initDebit);

        // 2. Period Movements
        $movements = $this->getAccountMovements($account->id, $fromDate, $toDate, $filters);

        $lines = [];
        $runningBalance = $initialBalance;
        $totalDebit  = 0.0;
        $totalCredit = 0.0;

        foreach ($movements as $m) {
            $deb = (float) $m->debit;
            $crd = (float) $m->credit;

            $totalDebit  += $deb;
            $totalCredit += $crd;

            $impact = $isDebitNormal ? ($deb - $crd) : ($crd - $deb);
            $runningBalance += $impact;

            $lines[] = [
                'id'              => $m->id,
                'date'            => $m->entry_date ? \Illuminate\Support\Carbon::parse($m->entry_date)->toDateString() : null,
                'entry_number'    => $m->entry_number,
                'entry_id'        => $m->journal_entry_id,
                'journal_name'    => $m->journalEntry?->journal?->translate(app()->getLocale())?->name
                    ?? $m->journalEntry?->journal?->code,
                'description'     => $m->line_description ?: $m->entry_narration,
                'reference'       => $m->reference_number,
                'partner_name'    => $m->partner_name,
                'debit'           => round($deb, 3),
                'credit'          => round($crd, 3),
                'running_balance' => round($runningBalance, 3),
            ];
        }

        $netMovement   = $isDebitNormal ? ($totalDebit - $totalCredit) : ($totalCredit - $totalDebit);
        $endingBalance = $initialBalance + $netMovement;

        return [
            'account'   => $account,
            'lines'     => $lines,
            'summary'   => [
                'initial_balance' => round($initialBalance, 3),
                'total_debit'     => round($totalDebit, 3),
                'total_credit'    => round($totalCredit, 3),
                'net_movement'    => round($netMovement, 3),
                'ending_balance'  => round($endingBalance, 3),
                'is_debit_normal' => $isDebitNormal,
            ],
            'filters'   => [
                'entity_id'      => $entityId,
                'account_id'     => $account->id,
                'cost_center_id' => $costCenterId,
                'journal_id'     => $journalId,
                'from_date'      => $fromDate,
                'to_date'        => $toDate,
                'status'         => $status,
            ],
        ];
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
        $fromDate = $filters['from_date'] ?? now()->startOfYear()->toDateString();
        $toDate   = $filters['to_date'] ?? now()->toDateString();
        $status   = $filters['status'] ?? JournalEntryStatus::POSTED->value;
        $config   = (array) config('accounting.cash_flow', []);

        // 1. Cash and bank accounts
        $cashAccountIds = $this->accountIdsByPrefix($config['cash_prefixes'] ?? ['1101'], $entityId);

        if ($cashAccountIds->isEmpty()) {
            // Fallback: any reconcilable asset account is treated as a treasury account
            $cashAccountIds = Account::query()
                ->where('is_active', true)
                ->where('account_type', AccountType::ASSET->value)
                ->where('reconcile', true)
                ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
                ->pluck('id');
        }

        $beginningSums = $this->sumsForAccounts($cashAccountIds, null, null, $status, $fromDate);
        $endingSums    = $this->sumsForAccounts($cashAccountIds, null, $toDate, $status);

        $beginningCash = round($beginningSums['debit'] - $beginningSums['credit'], 4);
        $endingCash    = round($endingSums['debit'] - $endingSums['credit'], 4);
        $actualChange  = round($endingCash - $beginningCash, 4);

        // 2. Operating: net profit for the period
        $incomeIds  = $this->accountIdsByType([AccountType::INCOME->value], $entityId);
        $expenseIds = $this->accountIdsByType([AccountType::EXPENSE->value], $entityId);

        $incomeSums  = $this->sumsForAccounts($incomeIds, $fromDate, $toDate, $status);
        $expenseSums = $this->sumsForAccounts($expenseIds, $fromDate, $toDate, $status);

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

        $receivableSums = $this->sumsForAccounts($receivableIds, $fromDate, $toDate, $status);
        $payableSums    = $this->sumsForAccounts($payableIds, $fromDate, $toDate, $status);
        $otherAssetSums = $this->sumsForAccounts($otherAssetIds, $fromDate, $toDate, $status);
        $otherLiabSums  = $this->sumsForAccounts($otherLiabIds, $fromDate, $toDate, $status);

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

        $investingSums = $this->sumsForAccounts($investingIds, $fromDate, $toDate, $status);
        $financingSums = $this->sumsForAccounts($financingIds, $fromDate, $toDate, $status);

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
    public function sumsForAccounts(Collection $accountIds, ?string $fromDate, ?string $toDate, string $status = 'posted', ?string $beforeDate = null): array
    {
        if ($accountIds->isEmpty()) {
            return ['debit' => 0.0, 'credit' => 0.0];
        }

        $query = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
            ->whereNull('journal_entries.deleted_at')
            ->whereIn('journal_entry_lines.account_id', $accountIds->all());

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
     * Journal Book (دفتر اليومية): every entry of a period with its lines, grouped
     * by journal, with per-journal and grand totals.
     */
    public function getJournalBookData(array $filters = []): array
    {
        $entityId  = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $journalId = !empty($filters['journal_id']) ? (int) $filters['journal_id'] : null;
        $fromDate  = $filters['from_date'] ?? now()->startOfMonth()->toDateString();
        $toDate    = $filters['to_date'] ?? now()->toDateString();
        $status    = $filters['status'] ?? JournalEntryStatus::POSTED->value;

        $entries = JournalEntry::query()
            ->with([
                'journal.translations',
                'entity.translations',
                'creator',
                'lines.account.translations',
                'lines.costCenter.translations',
            ])
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->when($journalId, fn ($q) => $q->where('journal_id', $journalId))
            ->whereBetween('entry_date', [$fromDate, $toDate])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderBy('entry_date')
            ->orderBy('journal_id')
            ->orderBy('entry_number')
            ->get();

        $journals = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $linesCount = 0;

        foreach ($entries as $entry) {
            $journalKey = $entry->journal_id ?? 0;
            $name = $entry->journal?->translate(app()->getLocale())?->name ?? $entry->journal?->code ?? __('No journal');

            if (!isset($journals[$journalKey])) {
                $journals[$journalKey] = [
                    'journal' => $entry->journal,
                    'name' => $name,
                    'entries' => [],
                    'total_debit' => 0.0,
                    'total_credit' => 0.0,
                    'entries_count' => 0,
                ];
            }

            $journals[$journalKey]['entries'][] = $entry;
            $journals[$journalKey]['total_debit'] += (float) $entry->total_debit;
            $journals[$journalKey]['total_credit'] += (float) $entry->total_credit;
            $journals[$journalKey]['entries_count']++;

            $totalDebit += (float) $entry->total_debit;
            $totalCredit += (float) $entry->total_credit;
            $linesCount += $entry->lines->count();
        }

        foreach ($journals as &$group) {
            $group['total_debit'] = round($group['total_debit'], 3);
            $group['total_credit'] = round($group['total_credit'], 3);
        }
        unset($group);

        return [
            'journals' => array_values($journals),
            'summary' => [
                'entries_count' => $entries->count(),
                'lines_count' => $linesCount,
                'total_debit' => round($totalDebit, 3),
                'total_credit' => round($totalCredit, 3),
                'is_balanced' => abs($totalDebit - $totalCredit) < 0.0005,
            ],
            'filters' => [
                'entity_id' => $entityId,
                'journal_id' => $journalId,
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'status' => $status,
            ],
        ];
    }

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
