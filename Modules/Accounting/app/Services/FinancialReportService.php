<?php

namespace Modules\Accounting\Services;

use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\CostCenter;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Repositories\Contracts\CostCenterRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\FinancialReportRepositoryInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinancialReportService
{
    /** Entries on one page of the journal book. */
    private const JOURNAL_BOOK_PER_PAGE = 50;

    /** Above this many entries the printed journal book gives each journal's totals only. */
    private const JOURNAL_BOOK_PRINT_LIMIT = 10000;

    /**
     * FinancialReportService constructor.
     */
    public function __construct(
        protected FinancialReportRepositoryInterface $reportRepository,
        protected CostCenterRepositoryInterface $costCenters,
        protected ReportPrintService $reportPrint,
        protected StatementService $statements
    ) {}

    //--------------------------------------------------

    /**
     * Get dropdown options for filters (entities, journals, accounts, cost centers).
     */
    public function getFilterOptions(?int $entityId = null): array
    {
        $entities = Entity::with('translations')->where('status', 'active')->get();

        $journalsQuery = Journal::with('translations')->where('is_active', true);
        if ($entityId) {
            $journalsQuery->where('entity_id', $entityId);
        }
        $journals = $journalsQuery->get();

        $accountsQuery = Account::with('translations')->where('is_active', true)->orderBy('code');
        if ($entityId) {
            $accountsQuery->where('entity_id', $entityId);
        }
        $accounts = $accountsQuery->get();

        $costCenters = CostCenter::with('translations')->where('status', 'active')->orderBy('code')->get();

        return [
            'entities'    => $entities,
            'journals'    => $journals,
            'accounts'    => $accounts,
            'costCenters' => $costCenters,
        ];
    }

    //--------------------------------------------------

    /**
     * Cost center the report is filtered by, named on the printed copy.
     */
    protected function filteredCostCenter(array $filters): ?CostCenter
    {
        return !empty($filters['cost_center_id'])
            ? $this->costCenters->find((int) $filters['cost_center_id'])
            : null;
    }

    //--------------------------------------------------

    /**
     * The income statement or the balance sheet on the screen, with its filters.
     */
    public function getStatementReport(string $report, array $filters): array
    {
        return [
            ...$this->statements->report($report, $filters),
            'filterOptions' => $this->getFilterOptions($filters['entity_id'] ?? null),
            ...$this->reportPrint->forIndex(),
        ];
    }

    //--------------------------------------------------

    /**
     * A statement on paper, down to the level the screen was opened to.
     */
    public function getStatementPrintData(string $report, array $filters, ?int $templateId): array
    {
        $data = $this->statements->report($report, $filters);

        return [
            ...$data,
            'rows' => $this->statements->rowsToLevel($data['rows'], (int) ($filters['level'] ?? 0)),
            'filteredCostCenter' => $this->filteredCostCenter($filters),
            ...$this->reportPrint->forPrint($templateId),
        ];
    }

    //--------------------------------------------------

    /**
     * Get data for Trial Balance index view with filters and available options.
     */
    public function getTrialBalanceReport(array $filters = []): array
    {
        $reportData = $this->reportRepository->getTrialBalanceData($filters);
        $filterOptions = $this->getFilterOptions($filters['entity_id'] ?? null);

        return array_merge($reportData, [
            'filterOptions'   => $filterOptions,
            'deepestLevel'    => (int) $filterOptions['accounts']->max('level'),
            ...$this->reportPrint->forIndex(),
        ]);
    }

    //--------------------------------------------------

    /**
     * Get data for printing Trial Balance.
     */
    public function getTrialBalancePrintData(array $filters = [], ?int $templateId = null): array
    {
        $reportData = $this->reportRepository->getTrialBalanceData($filters);

        return array_merge($reportData, [
            'filteredCostCenter' => $this->filteredCostCenter($filters),
            ...$this->reportPrint->forPrint($templateId),
        ]);
    }

    //--------------------------------------------------

    /**
     * Export Trial Balance as downloadable CSV.
     */
    public function exportTrialBalanceCsv(array $filters = []): StreamedResponse
    {
        $reportData = $this->reportRepository->getTrialBalanceData($filters);
        $rows       = $reportData['rows'];
        $summary    = $reportData['summary'];
        $withLevels = $reportData['filters']['is_tree'];

        $filename = 'trial_balance_' . now()->format('Y_m_d_His') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        return response()->stream(function () use ($rows, $summary, $withLevels) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // Headers
            fputcsv($handle, [
                __('Account Code'),
                __('Account Name'),
                ...($withLevels ? [__('Level')] : []),
                __('Opening Balance - Debit'),
                __('Opening Balance - Credit'),
                __('Period Movements - Debit'),
                __('Period Movements - Credit'),
                __('Closing Balance - Debit'),
                __('Closing Balance - Credit'),
            ]);

            foreach ($rows as $r) {
                $acc = $r['account'];
                fputcsv($handle, [
                    $acc->code,
                    $acc->name,
                    ...($withLevels ? [$acc->level] : []),
                    $r['initial_debit'] > 0 ? number_format($r['initial_debit'], 3, '.', '') : '',
                    $r['initial_credit'] > 0 ? number_format($r['initial_credit'], 3, '.', '') : '',
                    $r['period_debit'] > 0 ? number_format($r['period_debit'], 3, '.', '') : '',
                    $r['period_credit'] > 0 ? number_format($r['period_credit'], 3, '.', '') : '',
                    $r['ending_debit'] > 0 ? number_format($r['ending_debit'], 3, '.', '') : '',
                    $r['ending_credit'] > 0 ? number_format($r['ending_credit'], 3, '.', '') : '',
                ]);
            }

            // Summary Totals
            fputcsv($handle, [
                __('Grand Total'),
                '',
                ...($withLevels ? [''] : []),
                number_format($summary['initial_debit'], 3, '.', ''),
                number_format($summary['initial_credit'], 3, '.', ''),
                number_format($summary['period_debit'], 3, '.', ''),
                number_format($summary['period_credit'], 3, '.', ''),
                number_format($summary['ending_debit'], 3, '.', ''),
                number_format($summary['ending_credit'], 3, '.', ''),
            ]);

            fclose($handle);
        }, 200, $headers);
    }

    //--------------------------------------------------

    /**
     * Get data for Cash Flow Statement index view.
     */
    public function getCashFlowReport(array $filters = []): array
    {
        $reportData = $this->reportRepository->getCashFlowData($filters);
        $filterOptions = $this->getFilterOptions($filters['entity_id'] ?? null);

        return array_merge($reportData, [
            'filterOptions'   => $filterOptions,
            ...$this->reportPrint->forIndex(),
        ]);
    }

    //--------------------------------------------------

    /**
     * Get data for printing Cash Flow Statement.
     */
    public function getCashFlowPrintData(array $filters = [], ?int $templateId = null): array
    {
        $reportData = $this->reportRepository->getCashFlowData($filters);

        return array_merge($reportData, [
            ...$this->reportPrint->forPrint($templateId),
            'filteredCostCenter' => $this->filteredCostCenter($filters),
        ]);
    }

    //--------------------------------------------------

    /**
     * Export Cash Flow Statement to CSV.
     */
    public function exportCashFlowCsv(array $filters = []): StreamedResponse
    {
        $reportData = $this->reportRepository->getCashFlowData($filters);
        $op  = $reportData['operating'];
        $inv = $reportData['investing'];
        $fin = $reportData['financing'];
        $sum = $reportData['summary'];

        $filename = 'cash_flow_statement_' . now()->format('Y_m_d_His') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        return response()->stream(function () use ($op, $inv, $fin, $sum) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, [__('Statement of Cash Flows')]);
            fputcsv($handle, []);

            // Operating
            fputcsv($handle, [__('1. Operating Activities')]);
            fputcsv($handle, [__('Net Income from Operations'), number_format($op['net_income'], 3, '.', '')]);
            fputcsv($handle, [__('Change in Accounts Receivable'), number_format($op['change_ar'], 3, '.', '')]);
            fputcsv($handle, [__('Change in Accounts Payable'), number_format($op['change_ap'], 3, '.', '')]);
            fputcsv($handle, [__('Net Cash Flows from Operating Activities'), number_format($op['subtotal'], 3, '.', '')]);
            fputcsv($handle, []);

            // Investing
            fputcsv($handle, [__('2. Investing Activities')]);
            fputcsv($handle, [__('Change in Non-Current (Fixed) Assets'), number_format($inv['fixed_assets_change'], 3, '.', '')]);
            fputcsv($handle, [__('Net Cash Flows from Investing Activities'), number_format($inv['subtotal'], 3, '.', '')]);
            fputcsv($handle, []);

            // Financing
            fputcsv($handle, [__('3. Financing Activities')]);
            fputcsv($handle, [__('Change in Equity and Financing'), number_format($fin['equity_loans_change'], 3, '.', '')]);
            fputcsv($handle, [__('Net Cash Flows from Financing Activities'), number_format($fin['subtotal'], 3, '.', '')]);
            fputcsv($handle, []);

            // Summary
            fputcsv($handle, [__('Beginning Cash Balance'), number_format($sum['beginning_cash'], 3, '.', '')]);
            fputcsv($handle, [__('Net Change in Cash'), number_format($sum['net_cash_change'], 3, '.', '')]);
            fputcsv($handle, [__('Ending Cash Balance'), number_format($sum['ending_cash'], 3, '.', '')]);

            fclose($handle);
        }, 200, $headers);
    }

    //--------------------------------------------------

    /**
     * Get data for Cost Center Performance Report index view.
     */
    public function getCostCenterReport(array $filters = []): array
    {
        $reportData = $this->reportRepository->getCostCenterReportData($filters);
        $filterOptions = $this->getFilterOptions($filters['entity_id'] ?? null);

        return array_merge($reportData, [
            'filterOptions'   => $filterOptions,
            ...$this->reportPrint->forIndex(),
        ]);
    }

    //--------------------------------------------------

    /**
     * Get data for printing Cost Center Performance Report.
     */
    public function getCostCenterReportPrintData(array $filters = [], ?int $templateId = null): array
    {
        $reportData = $this->reportRepository->getCostCenterReportData($filters);

        return array_merge($reportData, [
            ...$this->reportPrint->forPrint($templateId),
            'filteredCostCenter' => $this->filteredCostCenter($filters),
        ]);
    }

    //--------------------------------------------------

    /**
     * Export Cost Center Performance Report to CSV.
     */
    public function exportCostCenterReportCsv(array $filters = []): StreamedResponse
    {
        $reportData = $this->reportRepository->getCostCenterReportData($filters);
        $rows       = $reportData['rows'];
        $summary    = $reportData['summary'];

        $filename = 'cost_center_report_' . now()->format('Y_m_d_His') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        return response()->stream(function () use ($rows, $summary) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, [__('Cost Center Performance Report')]);
            fputcsv($handle, []);

            fputcsv($handle, [
                __('Cost Center Code'),
                __('Cost Center Name'),
                __('Total Revenues'),
                __('Total Expenses'),
                __('Net Profit / (Loss)'),
                __('Profit Margin %'),
            ]);

            foreach ($rows as $r) {
                $cc = $r['cost_center'];
                fputcsv($handle, [
                    $cc ? $cc->code : '—',
                    $cc ? $cc->name : __('Unassigned to Cost Center'),
                    number_format($r['revenues'], 3, '.', ''),
                    number_format($r['expenses'], 3, '.', ''),
                    number_format($r['net_profit'], 3, '.', ''),
                    $r['profit_margin'] . '%',
                ]);
            }

            fputcsv($handle, []);
            fputcsv($handle, [
                __('Grand Total'),
                '',
                number_format($summary['total_revenues'], 3, '.', ''),
                number_format($summary['total_expenses'], 3, '.', ''),
                number_format($summary['net_profit'], 3, '.', ''),
                $summary['profit_margin'] . '%',
            ]);

            fclose($handle);
        }, 200, $headers);
    }

    //--------------------------------------------------

    /**
     * Journal Book (دفتر اليومية): the period's totals and one page of its entries.
     */
    public function getJournalBookReport(array $filters = []): array
    {
        $reportData = $this->reportRepository->getJournalBookData($filters);
        $entries = $this->reportRepository->paginateJournalBookEntries(
            $filters,
            self::JOURNAL_BOOK_PER_PAGE,
            $reportData['summary']['entries_count']
        );
        $filterOptions = $this->getFilterOptions($filters['entity_id'] ?? null);

        return array_merge($reportData, [
            'entries'         => $entries->withQueryString(),
            'pageJournals'    => $entries->getCollection()->groupBy(fn ($entry) => (int) $entry->journal_id),
            'filterOptions'   => $filterOptions,
            ...$this->reportPrint->forIndex(),
        ]);
    }

    //--------------------------------------------------

    /**
     * Data for printing the Journal Book.
     */
    public function getJournalBookPrintData(array $filters = [], ?int $templateId = null): array
    {
        $reportData = $this->reportRepository->getJournalBookData($filters);
        $entriesOmitted = $reportData['summary']['entries_count'] > self::JOURNAL_BOOK_PRINT_LIMIT;

        return array_merge($reportData, [
            ...$this->reportPrint->forPrint($templateId),
            'journals'       => $entriesOmitted ? $reportData['journals'] : $this->withJournalBookEntries($reportData['journals'], $filters),
            'entriesOmitted' => $entriesOmitted,
            'filteredCostCenter' => $this->filteredCostCenter($filters),
        ]);
    }

    //--------------------------------------------------

    /**
     * Give each journal of the book its entries, which are read only while they are written out.
     */
    private function withJournalBookEntries(array $journals, array $filters): array
    {
        return array_map(fn (array $journal) => [
            ...$journal,
            'entries' => $this->reportRepository->journalBookEntries($filters, $journal['id']),
        ], $journals);
    }

    //--------------------------------------------------

    /**
     * Export the Journal Book to CSV (UTF-8 BOM for Excel).
     */
    public function exportJournalBookCsv(array $filters = []): StreamedResponse
    {
        $reportData = $this->reportRepository->getJournalBookData($filters);
        $journals = $this->withJournalBookEntries($reportData['journals'], $filters);
        $summary  = $reportData['summary'];

        $filename = 'journal_book_' . now()->format('Y_m_d_His') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        return response()->stream(function () use ($journals, $summary) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, [
                __('Journal'),
                __('Entry Number'),
                __('Date'),
                __('Account Code'),
                __('Account Name'),
                __('Description'),
                __('Cost Center'),
                __('Debit'),
                __('Credit'),
                __('Status'),
            ]);

            foreach ($journals as $group) {
                foreach ($group['entries'] as $entry) {
                    foreach ($entry->lines as $line) {
                        fputcsv($handle, [
                            $group['name'],
                            $entry->entry_number,
                            $entry->entry_date?->format('Y-m-d'),
                            $line->account?->code,
                            $line->account?->name,
                            $line->description ?: $entry->narration,
                            $line->costCenter?->name,
                            number_format((float) $line->debit, 3, '.', ''),
                            number_format((float) $line->credit, 3, '.', ''),
                            $entry->status?->label(),
                        ]);
                    }
                }

                fputcsv($handle, [
                    __('Total') . ' - ' . $group['name'],
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    number_format($group['total_debit'], 3, '.', ''),
                    number_format($group['total_credit'], 3, '.', ''),
                    '',
                ]);
            }

            fputcsv($handle, []);
            fputcsv($handle, [
                __('Grand Total'),
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                number_format($summary['total_debit'], 3, '.', ''),
                number_format($summary['total_credit'], 3, '.', ''),
                '',
            ]);

            fclose($handle);
        }, 200, $headers);
    }
}
