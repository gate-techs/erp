<?php

namespace Tests\Feature\Accounting;

use Illuminate\Validation\ValidationException;
use Modules\Accounting\Enums\BankReconciliationStatus;
use Modules\Accounting\Services\BankReconciliationService;
use Modules\Accounting\Services\JournalEntryService;

class BankReconciliationTest extends AccountingTestCase
{
    protected function service(): BankReconciliationService
    {
        return app(BankReconciliationService::class);
    }

    protected function postPair($debit, $credit, float $amount, string $date): void
    {
        $service = app(JournalEntryService::class);
        $lines = [$this->debit($debit, $amount), $this->credit($credit, $amount)];
        $entry = $service->create($this->entryPayload($lines, ['entry_date' => $date]), $lines, $this->user->id);
        $service->post($entry->id, $this->user->id);
    }

    protected function seedBankActivity(): void
    {
        $this->postPair($this->accounts['bank'], $this->accounts['revenue'], 5000, '2026-03-01');
        $this->postPair($this->accounts['expense'], $this->accounts['bank'], 1200, '2026-03-05');
    }

    protected function itemsFromWorkspace(int $cashAccountId): array
    {
        $workspace = $this->service()->getWorkspaceData($cashAccountId, '2026-03-31', 3800);

        return $workspace['unreconciledLines']->map(fn ($line) => [
            'journal_entry_line_id' => $line->id,
            'transaction_date' => $line->entry->entry_date->toDateString(),
            'debit' => (float) $line->debit,
            'credit' => (float) $line->credit,
            'is_cleared' => true,
        ])->all();
    }

    public function test_the_book_balance_is_the_net_posted_movement_on_the_cash_account(): void
    {
        $this->seedBankActivity();
        $cash = $this->makeCashAccount($this->accounts['bank']);

        $this->assertEqualsWithDelta(3800.0, $this->service()->getWorkspaceData($cash->id, '2026-03-31', 3800)['bookBalance'], 0.0001);
    }

    public function test_only_posted_and_unreconciled_lines_are_offered(): void
    {
        $this->seedBankActivity();
        $cash = $this->makeCashAccount($this->accounts['bank']);

        $service = app(JournalEntryService::class);
        $lines = [$this->debit($this->accounts['bank'], 999), $this->credit($this->accounts['revenue'], 999)];
        $service->create($this->entryPayload($lines, ['entry_date' => '2026-03-06']), $lines, $this->user->id);

        $workspace = $this->service()->getWorkspaceData($cash->id, '2026-03-31', 3800);

        $this->assertCount(2, $workspace['unreconciledLines']);
        $this->assertEqualsWithDelta(3800.0, $workspace['bookBalance'], 0.0001);
    }

    public function test_a_reconciliation_can_be_saved_as_a_draft_then_completed_when_it_balances(): void
    {
        $this->seedBankActivity();
        $cash = $this->makeCashAccount($this->accounts['bank']);

        $reconciliation = $this->service()->saveReconciliation([
            'cash_account_id' => $cash->id,
            'statement_date' => '2026-03-31',
            'statement_balance' => 3800,
            'items' => $this->itemsFromWorkspace($cash->id),
        ]);

        $this->assertSame(BankReconciliationStatus::DRAFT, $reconciliation->status);
        $this->assertSame('REC-2026-0001', $reconciliation->reconciliation_number);
        $this->assertEqualsWithDelta(3800.0, (float) $reconciliation->book_balance, 0.0001);
        $this->assertEqualsWithDelta(0.0, (float) $reconciliation->difference, 0.0001);
        $this->assertCount(2, $reconciliation->items);

        $completed = $this->service()->saveReconciliation([
            'id' => $reconciliation->id,
            'cash_account_id' => $cash->id,
            'statement_date' => '2026-03-31',
            'statement_balance' => 3800,
            'items' => $this->itemsFromWorkspace($cash->id),
        ], true);

        $this->assertSame(BankReconciliationStatus::COMPLETED, $completed->status);
        $this->assertNotNull($completed->reconciled_at);
    }

    public function test_completing_a_reconciliation_with_a_difference_is_refused(): void
    {
        $this->seedBankActivity();
        $cash = $this->makeCashAccount($this->accounts['bank']);

        $this->expectException(ValidationException::class);
        $this->service()->saveReconciliation([
            'cash_account_id' => $cash->id,
            'statement_date' => '2026-03-31',
            'statement_balance' => 4000,
            'items' => $this->itemsFromWorkspace($cash->id),
        ], true);
    }

    public function test_reconciled_lines_are_no_longer_offered_but_come_back_after_reopening(): void
    {
        $this->seedBankActivity();
        $cash = $this->makeCashAccount($this->accounts['bank']);

        $reconciliation = $this->service()->saveReconciliation([
            'cash_account_id' => $cash->id,
            'statement_date' => '2026-03-31',
            'statement_balance' => 3800,
            'items' => $this->itemsFromWorkspace($cash->id),
        ], true);

        $this->assertCount(0, $this->service()->getWorkspaceData($cash->id, '2026-03-31', 3800)['unreconciledLines']);

        $this->service()->reopenReconciliation($reconciliation->id);

        $this->assertCount(2, $this->service()->getWorkspaceData($cash->id, '2026-03-31', 3800)['unreconciledLines']);
    }

    public function test_a_completed_reconciliation_cannot_be_edited_or_deleted(): void
    {
        $this->seedBankActivity();
        $cash = $this->makeCashAccount($this->accounts['bank']);

        $reconciliation = $this->service()->saveReconciliation([
            'cash_account_id' => $cash->id,
            'statement_date' => '2026-03-31',
            'statement_balance' => 3800,
            'items' => $this->itemsFromWorkspace($cash->id),
        ], true);

        try {
            $this->service()->saveReconciliation([
                'id' => $reconciliation->id,
                'cash_account_id' => $cash->id,
                'statement_date' => '2026-03-31',
                'statement_balance' => 3800,
                'items' => [],
            ]);
            $this->fail('Completed reconciliation was edited');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->expectException(ValidationException::class);
        $this->service()->deleteReconciliation($reconciliation->id);
    }

    public function test_reconciliation_numbers_increment_per_entity(): void
    {
        $this->seedBankActivity();
        $cash = $this->makeCashAccount($this->accounts['bank']);

        $first = $this->service()->saveReconciliation([
            'cash_account_id' => $cash->id,
            'statement_date' => '2026-03-31',
            'statement_balance' => 3800,
            'items' => [],
        ]);

        $second = $this->service()->saveReconciliation([
            'cash_account_id' => $cash->id,
            'statement_date' => '2026-04-30',
            'statement_balance' => 3800,
            'items' => [],
        ]);

        $this->assertSame('REC-2026-0001', $first->reconciliation_number);
        $this->assertSame('REC-2026-0002', $second->reconciliation_number);
    }
}
