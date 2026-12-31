<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Accounting\Services\FinancialReportService;
use Modules\Accounting\Services\StatementService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinancialReportController extends Controller
{
    /**
     * FinancialReportController constructor.
     */
    public function __construct(
        protected FinancialReportService $reportService,
        protected StatementService $statements
    ) {}

    //--------------------------------------------------
    /** Filters of the trial balance, the income statement and the balance sheet. */
    protected function statementFilters(Request $request): array
    {
        return $request->only([
            'entity_id', 'cost_center_id', 'journal_id', 'from_date', 'to_date',
            'status', 'hide_zero', 'level', 'columns', 'basis', 'compare',
        ]);
    }

    //--------------------------------------------------
    /** With columns or a comparison the trial balance shows one balance in each column. */
    protected function isTrialBalanceInColumns(array $filters): bool
    {
        return ! empty($filters['columns']) || ! empty($filters['compare']);
    }

    //--------------------------------------------------

    /**
     * Display the Trial Balance report.
     */
    public function trialBalance(Request $request): View
    {
        $filters = $this->statementFilters($request);

        if ($this->isTrialBalanceInColumns($filters)) {
            return view('accounting::reports.trial-balance.index', $this->reportService->getStatementReport(StatementService::TRIAL_BALANCE, $filters));
        }

        $data = $this->reportService->getTrialBalanceReport($filters);

        return view('accounting::reports.trial-balance.index', $data);
    }

    //--------------------------------------------------

    /**
     * Render printable Trial Balance.
     */
    public function printTrialBalance(Request $request): View
    {
        $filters = $this->statementFilters($request);

        $templateId = $request->filled('template_id') ? (int) $request->get('template_id') : null;

        if ($this->isTrialBalanceInColumns($filters)) {
            return view('accounting::reports.trial-balance.print', $this->reportService->getStatementPrintData(StatementService::TRIAL_BALANCE, $filters, $templateId));
        }

        $data = $this->reportService->getTrialBalancePrintData($filters, $templateId);

        return view('accounting::reports.trial-balance.print', $data);
    }

    //--------------------------------------------------

    /**
     * Export Trial Balance to CSV.
     */
    public function exportTrialBalance(Request $request): StreamedResponse
    {
        $filters = $this->statementFilters($request);

        if ($this->isTrialBalanceInColumns($filters)) {
            return $this->statements->export(StatementService::TRIAL_BALANCE, $filters);
        }

        return $this->reportService->exportTrialBalanceCsv($filters);
    }

    //--------------------------------------------------

    /**
     * Render Income Statement (P&L) index report.
     */
    public function incomeStatement(Request $request): View
    {
        return view('accounting::reports.income-statement.index', $this->reportService->getStatementReport(StatementService::INCOME_STATEMENT, $this->statementFilters($request)));
    }

    //--------------------------------------------------

    /**
     * Render printable Income Statement.
     */
    public function printIncomeStatement(Request $request): View
    {
        return view('accounting::reports.income-statement.print', $this->reportService->getStatementPrintData(
            StatementService::INCOME_STATEMENT,
            $this->statementFilters($request),
            $request->integer('template_id') ?: null
        ));
    }

    //--------------------------------------------------

    /**
     * Export Income Statement to CSV.
     */
    public function exportIncomeStatement(Request $request): StreamedResponse
    {
        return $this->statements->export(StatementService::INCOME_STATEMENT, $this->statementFilters($request));
    }

    //--------------------------------------------------

    /**
     * Render Balance Sheet (قائمة المركز المالي / الميزانية العمومية).
     */
    public function balanceSheet(Request $request): View
    {
        return view('accounting::reports.balance-sheet.index', $this->reportService->getStatementReport(StatementService::BALANCE_SHEET, $this->statementFilters($request)));
    }

    //--------------------------------------------------

    /**
     * Render printable Balance Sheet.
     */
    public function printBalanceSheet(Request $request): View
    {
        return view('accounting::reports.balance-sheet.print', $this->reportService->getStatementPrintData(
            StatementService::BALANCE_SHEET,
            $this->statementFilters($request),
            $request->integer('template_id') ?: null
        ));
    }

    //--------------------------------------------------

    /**
     * Export Balance Sheet to CSV.
     */
    public function exportBalanceSheet(Request $request): StreamedResponse
    {
        return $this->statements->export(StatementService::BALANCE_SHEET, $this->statementFilters($request));
    }

    //--------------------------------------------------

    /**
     * Render Cash Flow Statement report.
     */
    public function cashFlow(Request $request): View
    {
        $filters = $request->only([
            'entity_id',
            'cost_center_id',
            'from_date',
            'to_date',
            'status',
        ]);

        $data = $this->reportService->getCashFlowReport($filters);

        return view('accounting::reports.cash-flow.index', $data);
    }

    //--------------------------------------------------

    /**
     * Render printable Cash Flow Statement.
     */
    public function printCashFlow(Request $request): View
    {
        $filters = $request->only([
            'entity_id',
            'cost_center_id',
            'from_date',
            'to_date',
            'status',
        ]);

        $templateId = $request->filled('template_id') ? (int) $request->get('template_id') : null;

        $data = $this->reportService->getCashFlowPrintData($filters, $templateId);

        return view('accounting::reports.cash-flow.print', $data);
    }

    //--------------------------------------------------

    /**
     * Export Cash Flow Statement to CSV.
     */
    public function exportCashFlow(Request $request): StreamedResponse
    {
        $filters = $request->only([
            'entity_id',
            'cost_center_id',
            'from_date',
            'to_date',
            'status',
        ]);

        return $this->reportService->exportCashFlowCsv($filters);
    }

    //--------------------------------------------------

    /**
     * Render Cost Center Performance report.
     */
    public function costCenterReport(Request $request): View
    {
        $filters = $request->only([
            'entity_id',
            'cost_center_id',
            'from_date',
            'to_date',
            'status',
            'hide_zero',
        ]);

        $data = $this->reportService->getCostCenterReport($filters);

        return view('accounting::reports.cost-center-report.index', $data);
    }

    //--------------------------------------------------

    /**
     * Render printable Cost Center Performance report.
     */
    public function printCostCenterReport(Request $request): View
    {
        $filters = $request->only([
            'entity_id',
            'cost_center_id',
            'from_date',
            'to_date',
            'status',
            'hide_zero',
        ]);

        $templateId = $request->filled('template_id') ? (int) $request->get('template_id') : null;

        $data = $this->reportService->getCostCenterReportPrintData($filters, $templateId);

        return view('accounting::reports.cost-center-report.print', $data);
    }

    //--------------------------------------------------

    /**
     * Export Cost Center Performance report to CSV.
     */
    public function exportCostCenterReport(Request $request): StreamedResponse
    {
        $filters = $request->only([
            'entity_id',
            'cost_center_id',
            'from_date',
            'to_date',
            'status',
            'hide_zero',
        ]);

        return $this->reportService->exportCostCenterReportCsv($filters);
    }

    //--------------------------------------------------

    /**
     * Journal Book report (دفتر اليومية) — index view.
     */
    public function journalBook(Request $request): View
    {
        $filters = $request->only([
            'entity_id',
            'cost_center_id',
            'journal_id',
            'from_date',
            'to_date',
            'status',
            'search',
        ]);

        $data = $this->reportService->getJournalBookReport($filters);

        return view('accounting::reports.journal-book.index', $data);
    }

    //--------------------------------------------------

    /**
     * Print the Journal Book.
     */
    public function printJournalBook(Request $request): View
    {
        $filters = $request->only([
            'entity_id',
            'cost_center_id',
            'journal_id',
            'from_date',
            'to_date',
            'status',
            'search',
        ]);

        $templateId = $request->filled('template_id') ? (int) $request->get('template_id') : null;

        $data = $this->reportService->getJournalBookPrintData($filters, $templateId);

        return view('accounting::reports.journal-book.print', $data);
    }

    //--------------------------------------------------

    /**
     * Export the Journal Book to CSV.
     */
    public function exportJournalBook(Request $request): StreamedResponse
    {
        $filters = $request->only([
            'entity_id',
            'cost_center_id',
            'journal_id',
            'from_date',
            'to_date',
            'status',
            'search',
        ]);

        return $this->reportService->exportJournalBookCsv($filters);
    }
}
