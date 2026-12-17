<?php

namespace Tests\Feature\Accounting;

use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Services\FinancialReportService;
use Modules\Accounting\Services\JournalEntryService;

/**
 * End-to-end figures for the reporting layer.
 *
 * Scenario (all posted, fiscal year 2026):
 *   Jan 02  Dr Cash 100,000 / Cr Capital 100,000
 *   Feb 10  Dr AR 30,000 / Cr Revenue 30,000
 *   Mar 10  Dr Cash 20,000 / Cr AR 20,000
 *   Mar 15  Dr Expense 8,000 / Cr Cash 8,000
 *   Apr 01  Dr Fixed assets 15,000 / Cr Cash 15,000
 */
class FinancialReportsTest extends AccountingTestCase
{
    protected function service(): FinancialReportService
    {
        return app(FinancialReportService::class);
    }

    protected function postPair(Account $debit, Account $credit, float $amount, string $date): JournalEntry
    {
        $service = app(JournalEntryService::class);
        $lines = [$this->debit($debit, $amount), $this->credit($credit, $amount)];
        $entry = $service->create($this->entryPayload($lines, ['entry_date' => $date]), $lines, $this->user->id);

        return $service->post($entry->id, $this->user->id);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $a = $this->accounts;
        $this->postPair($a['cash'], $a['capital'], 100000, '2026-01-02');
        $this->postPair($a['ar'], $a['revenue'], 30000, '2026-02-10');
        $this->postPair($a['cash'], $a['ar'], 20000, '2026-03-10');
        $this->postPair($a['expense'], $a['cash'], 8000, '2026-03-15');
        $this->postPair($a['fixed'], $a['cash'], 15000, '2026-04-01');
    }

    protected function filters(array $extra = []): array
    {
        return array_merge([
            'entity_id' => $this->entity->id,
            'from_date' => '2026-01-01',
            'to_date' => '2026-12-31',
        ], $extra);
    }

    //==================================================================
    // Trial balance
    //==================================================================

    public function test_trial_balance_totals_are_equal_and_match_the_expected_closing_balances(): void
    {
        $data = $this->service()->getTrialBalanceReport($this->filters());

        $this->assertEqualsWithDelta(173000.0, $data['summary']['period_debit'], 0.01);
        $this->assertEqualsWithDelta(173000.0, $data['summary']['period_credit'], 0.01);
        $this->assertEqualsWithDelta(130000.0, $data['summary']['ending_debit'], 0.01);
        $this->assertEqualsWithDelta(130000.0, $data['summary']['ending_credit'], 0.01);
        $this->assertTrue($data['summary']['is_balanced']);

        $balances = [];
        foreach ($data['rows'] as $row) {
            $balances[$row['account']->code] = [
                'debit' => $row['ending_debit'],
                'credit' => $row['ending_credit'],
            ];
        }

        $this->assertEqualsWithDelta(97000.0, $balances['11010101']['debit'], 0.01, 'cash');
        $this->assertEqualsWithDelta(10000.0, $balances['11040101']['debit'], 0.01, 'receivables');
        $this->assertEqualsWithDelta(15000.0, $balances['12010101']['debit'], 0.01, 'fixed assets');
        $this->assertEqualsWithDelta(8000.0, $balances['52010101']['debit'], 0.01, 'expense');
        $this->assertEqualsWithDelta(100000.0, $balances['31010101']['credit'], 0.01, 'capital');
        $this->assertEqualsWithDelta(30000.0, $balances['41010101']['credit'], 0.01, 'revenue');
    }

    public function test_trial_balance_initial_balances_come_from_entries_before_the_period(): void
    {
        $data = $this->service()->getTrialBalanceReport($this->filters([
            'from_date' => '2026-04-01',
            'to_date' => '2026-12-31',
        ]));

        $cash = collect($data['rows'])->firstWhere(fn ($r) => $r['account']->code === '11010101');

        $this->assertEqualsWithDelta(112000.0, $cash['initial_debit'], 0.01);
        $this->assertEqualsWithDelta(15000.0, $cash['period_credit'], 0.01);
        $this->assertEqualsWithDelta(97000.0, $cash['ending_debit'], 0.01);
    }

    public function test_draft_entries_are_excluded_from_reports(): void
    {
        $service = app(JournalEntryService::class);
        $lines = [$this->debit($this->accounts['expense'], 5000), $this->credit($this->accounts['cash'], 5000)];
        $service->create($this->entryPayload($lines, ['entry_date' => '2026-05-01']), $lines, $this->user->id);

        $data = $this->service()->getTrialBalanceReport($this->filters());
        $cash = collect($data['rows'])->firstWhere(fn ($r) => $r['account']->code === '11010101');

        $this->assertEqualsWithDelta(97000.0, $cash['ending_debit'], 0.01);
    }

    //==================================================================
    // General ledger
    //==================================================================

    public function test_general_ledger_running_balance_follows_every_movement(): void
    {
        $data = $this->service()->getGeneralLedgerReport($this->filters(['account_id' => $this->accounts['cash']->id]));

        $this->assertCount(1, $data['accounts']);
        $account = $data['accounts'][0];

        $this->assertEqualsWithDelta(0.0, $account['initial_net'], 0.01);
        $this->assertEqualsWithDelta(120000.0, $account['period_debit'], 0.01);
        $this->assertEqualsWithDelta(23000.0, $account['period_credit'], 0.01);
        $this->assertEqualsWithDelta(97000.0, $account['ending_net'], 0.01);

        $running = $account['movements']->pluck('running_balance')->all();
        $this->assertEqualsWithDelta([100000.0, 120000.0, 112000.0, 97000.0], $running, 0.01);
    }

    //==================================================================
    // Income statement
    //==================================================================

    public function test_income_statement_reports_revenue_expense_and_net_profit(): void
    {
        $data = $this->service()->getIncomeStatementReport($this->filters());

        $this->assertEqualsWithDelta(30000.0, $data['summary']['total_revenues'], 0.01);
        $this->assertEqualsWithDelta(8000.0, $data['summary']['total_expenses'], 0.01);
        $this->assertEqualsWithDelta(22000.0, $data['summary']['net_profit'], 0.01);
        $this->assertTrue($data['summary']['is_profitable']);
        $this->assertEqualsWithDelta(73.33, $data['summary']['profit_margin'], 0.01);
    }

    //==================================================================
    // Balance sheet
    //==================================================================

    public function test_balance_sheet_balances_with_current_period_profit(): void
    {
        $data = $this->service()->getBalanceSheetReport($this->filters());

        $this->assertEqualsWithDelta(122000.0, $data['summary']['total_assets'], 0.01);
        $this->assertEqualsWithDelta(0.0, $data['summary']['total_liabilities'], 0.01);
        $this->assertEqualsWithDelta(22000.0, $data['summary']['current_period_profit'], 0.01);
        $this->assertEqualsWithDelta(122000.0, $data['summary']['total_equity'], 0.01);
        $this->assertTrue($data['summary']['is_balanced']);
        $this->assertEqualsWithDelta(0.0, $data['summary']['difference'], 0.01);
    }

    //==================================================================
    // Account statement
    //==================================================================

    public function test_account_statement_shows_dates_entry_numbers_and_descriptions(): void
    {
        $data = $this->service()->getAccountStatementReport($this->filters(['account_id' => $this->accounts['cash']->id]));

        $this->assertCount(4, $data['lines']);
        $first = $data['lines'][0];

        $this->assertSame('2026-01-02', $first['date']);
        $this->assertNotEmpty($first['entry_number']);
        $this->assertSame('سطر مدين', $first['description']);
        $this->assertNotEmpty($first['journal_name']);
        $this->assertEqualsWithDelta(100000.0, $first['running_balance'], 0.01);
        $this->assertEqualsWithDelta(97000.0, $data['summary']['ending_balance'], 0.01);
    }

    public function test_account_statement_falls_back_to_the_entry_narration_when_a_line_has_no_description(): void
    {
        $service = app(JournalEntryService::class);
        $lines = [
            ['account_id' => $this->accounts['cash']->id, 'debit' => 500, 'credit' => 0],
            ['account_id' => $this->accounts['capital']->id, 'debit' => 0, 'credit' => 500],
        ];
        $entry = $service->create($this->entryPayload($lines, ['entry_date' => '2026-07-01', 'narration' => 'بيان القيد']), $lines, $this->user->id);
        $service->post($entry->id, $this->user->id);

        $data = $this->service()->getAccountStatementReport($this->filters(['account_id' => $this->accounts['cash']->id]));

        $last = collect($data['lines'])->last();
        $this->assertSame('بيان القيد', $last['description']);
        $this->assertSame('2026-07-01', $last['date']);
        $this->assertSame($entry->entry_number, $last['entry_number']);
    }

    //==================================================================
    // Cash flow
    //==================================================================

    public function test_cash_flow_statement_ties_to_the_actual_cash_movement(): void
    {
        $data = $this->service()->getCashFlowReport($this->filters());

        $this->assertEqualsWithDelta(0.0, $data['summary']['beginning_cash'], 0.01);
        $this->assertEqualsWithDelta(97000.0, $data['summary']['ending_cash'], 0.01);
        $this->assertEqualsWithDelta(97000.0, $data['summary']['net_cash_change'], 0.01);

        $this->assertEqualsWithDelta(22000.0, $data['operating']['net_income'], 0.01);
        $this->assertEqualsWithDelta(-10000.0, $data['operating']['change_ar'], 0.01);
        $this->assertEqualsWithDelta(-15000.0, $data['investing']['subtotal'], 0.01);
        $this->assertEqualsWithDelta(100000.0, $data['financing']['subtotal'], 0.01);

        $this->assertTrue($data['summary']['is_reconciled'], 'Cash flow must tie to the cash accounts');
        $this->assertEqualsWithDelta(0.0, $data['summary']['difference'], 0.01);
    }

    public function test_cash_flow_beginning_balance_reflects_earlier_activity(): void
    {
        $data = $this->service()->getCashFlowReport($this->filters([
            'from_date' => '2026-03-01',
            'to_date' => '2026-12-31',
        ]));

        $this->assertEqualsWithDelta(100000.0, $data['summary']['beginning_cash'], 0.01);
        $this->assertEqualsWithDelta(97000.0, $data['summary']['ending_cash'], 0.01);
        $this->assertEqualsWithDelta(-3000.0, $data['summary']['net_cash_change'], 0.01);
        $this->assertTrue($data['summary']['is_reconciled']);
    }

    //==================================================================
    // Cost centers
    //==================================================================

    public function test_cost_center_report_splits_profit_per_center(): void
    {
        $cc = $this->makeCostCenter('CC-100');
        $service = app(JournalEntryService::class);
        $lines = [
            $this->debit($this->accounts['expense'], 3000, ['cost_center_id' => $cc->id]),
            $this->credit($this->accounts['cash'], 3000, ['cost_center_id' => $cc->id]),
        ];
        $entry = $service->create($this->entryPayload($lines, ['entry_date' => '2026-06-01']), $lines, $this->user->id);
        $service->post($entry->id, $this->user->id);

        $data = $this->service()->getCostCenterReport($this->filters(['hide_zero' => 0]));

        $row = collect($data['rows'])->firstWhere(fn ($r) => $r['cost_center'] && $r['cost_center']->id === $cc->id);

        $this->assertNotNull($row);
        $this->assertEqualsWithDelta(3000.0, $row['expenses'], 0.01);
        $this->assertEqualsWithDelta(-3000.0, $row['net_profit'], 0.01);
    }
}
