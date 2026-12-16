<?php

namespace Tests\Feature\Accounting;

use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Models\FiscalYear;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\LockDate;
use Modules\Accounting\Models\PostingRule;
use Modules\Accounting\Services\FiscalYearClosingService;
use Modules\Accounting\Services\PostingRuleService;
use Spatie\Permission\Middleware\PermissionMiddleware;

/**
 * Year-end closing: zero the income and expense balances into retained
 * earnings, driven by the closing routing rule, once per fiscal year.
 */
class FiscalYearClosingTest extends AccountingTestCase
{
    protected FiscalYearClosingService $closing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(PermissionMiddleware::class);
        $this->user->forceFill(['email_verified_at' => now()])->save();

        $this->closing = app(FiscalYearClosingService::class);
    }

    protected function configureClosingRule(?string $retained = 'retained', bool $active = true): PostingRule
    {
        app(PostingRuleService::class)->ensureDefaultRulesForEntity($this->entity->id);

        $rule = PostingRule::where('entity_id', $this->entity->id)
            ->where('rule_key', PostingRuleService::RULE_FISCAL_YEAR_CLOSING)
            ->firstOrFail();

        $rule->update([
            'debit_account_id' => null,
            'credit_account_id' => $retained ? $this->accounts[$retained]->id : null,
            'journal_id' => $this->journal->id,
            'is_active' => $active,
        ]);

        return $rule->fresh();
    }

    protected function revenue(float $amount, string $date = '2026-04-01'): JournalEntry
    {
        return $this->postedEntry($this->accounts['cash'], $this->accounts['revenue'], $amount, $date);
    }

    protected function expense(float $amount, string $date = '2026-05-01'): JournalEntry
    {
        return $this->postedEntry($this->accounts['expense'], $this->accounts['cash'], $amount, $date);
    }

    public function test_preview_totals_revenue_expense_and_net(): void
    {
        $this->configureClosingRule();
        $this->revenue(1000);
        $this->expense(400);

        $preview = $this->closing->preview($this->fiscalYear);

        $this->assertSame(1000.0, (float) $preview['revenue']);
        $this->assertSame(400.0, (float) $preview['expense']);
        $this->assertSame(600.0, (float) $preview['net']);
        $this->assertSame('profit', $preview['result']);
        $this->assertCount(2, $preview['lines']);
        $this->assertTrue($preview['allowed']);
    }

    public function test_closing_is_blocked_when_the_rule_is_missing_its_account(): void
    {
        $this->configureClosingRule(null);
        $this->revenue(500);

        $preview = $this->closing->preview($this->fiscalYear);

        $this->assertFalse($preview['allowed']);
        $this->assertStringContainsString('الأرباح المحتجزة', implode(' ', $preview['blockers']));
    }

    public function test_closing_is_blocked_when_the_rule_is_stopped(): void
    {
        $this->configureClosingRule('retained', false);
        $this->revenue(500);

        $preview = $this->closing->preview($this->fiscalYear);

        $this->assertFalse($preview['allowed']);
        $this->assertStringContainsString('موقوفة', implode(' ', $preview['blockers']));
    }

    public function test_closing_is_blocked_by_draft_entries_inside_the_year(): void
    {
        $this->configureClosingRule();
        $this->revenue(500);

        $lines = [$this->debit($this->accounts['cash'], 100), $this->credit($this->accounts['revenue'], 100)];
        app(\Modules\Accounting\Services\JournalEntryService::class)->create(
            $this->entryPayload($lines, ['entry_date' => '2026-06-01']),
            $lines,
            $this->user->id
        );

        $preview = $this->closing->preview($this->fiscalYear);

        $this->assertFalse($preview['allowed']);
        $this->assertStringContainsString('قيد مسودة', implode(' ', $preview['blockers']));
    }

    public function test_closing_is_blocked_by_a_lock_date(): void
    {
        $this->configureClosingRule();
        $this->revenue(500);

        LockDate::create([
            'entity_id' => $this->entity->id,
            'fiscal_year_lock_date' => '2026-12-31',
            'updated_by' => $this->user->id,
        ]);

        $preview = $this->closing->preview($this->fiscalYear);

        $this->assertFalse($preview['allowed']);
        $this->assertStringContainsString('مقفولة', implode(' ', $preview['blockers']));
    }

    public function test_close_posts_the_closing_entry_and_closes_the_year(): void
    {
        $this->configureClosingRule();
        $this->revenue(1000);
        $this->expense(400);

        $entry = $this->closing->close($this->fiscalYear, $this->user->id);
        $entry = $entry->fresh();

        $this->assertTrue($entry->isPosted());
        $this->assertSame(JournalEntryType::CLOSING->value, $entry->entry_type->value);
        $this->assertSame('CLOSE-FY-' . $this->fiscalYear->id, $entry->source_reference);
        $this->assertEqualsWithDelta(1000.0, (float) $entry->total_debit, 0.001);
        $this->assertEqualsWithDelta(1000.0, (float) $entry->total_credit, 0.001);

        $this->assertSame($this->fiscalYear->id, $entry->fiscal_year_id);
        $this->assertSame('closed', $this->fiscalYear->fresh()->status);
        $this->assertNotNull($this->fiscalYear->fresh()->closed_at);

        // The revenue account is debited by its balance, the expense account
        // credited by its balance, and retained earnings carries the net.
        $lines = $entry->lines()->get()->keyBy('account_id');
        $this->assertEqualsWithDelta(1000.0, (float) $lines[$this->accounts['revenue']->id]->debit, 0.001);
        $this->assertEqualsWithDelta(400.0, (float) $lines[$this->accounts['expense']->id]->credit, 0.001);
        $this->assertEqualsWithDelta(600.0, (float) $lines[$this->accounts['retained']->id]->credit, 0.001);
    }

    public function test_a_loss_year_debits_retained_earnings(): void
    {
        $this->configureClosingRule();
        $this->revenue(300);
        $this->expense(800);

        $entry = $this->closing->close($this->fiscalYear, $this->user->id)->fresh();

        $lines = $entry->lines()->get()->keyBy('account_id');
        $this->assertEqualsWithDelta(500.0, (float) $lines[$this->accounts['retained']->id]->debit, 0.001);
    }

    public function test_the_year_cannot_be_closed_twice(): void
    {
        $this->configureClosingRule();
        $this->revenue(500);

        $this->closing->close($this->fiscalYear, $this->user->id);

        $preview = $this->closing->preview($this->fiscalYear->fresh());
        $this->assertFalse($preview['allowed']);
        $this->assertStringContainsString('مقفولة بالفعل', implode(' ', $preview['blockers']));

        $this->expectException(\RuntimeException::class);
        $this->closing->close($this->fiscalYear->fresh(), $this->user->id);
    }

    public function test_the_closing_entry_reference_is_unique(): void
    {
        $this->configureClosingRule();
        $this->revenue(500);

        $entry = $this->closing->close($this->fiscalYear, $this->user->id);

        $this->expectException(\Illuminate\Database\QueryException::class);

        JournalEntry::create([
            'entity_id' => $this->entity->id,
            'journal_id' => $this->journal->id,
            'entry_number' => 'DUP-CLOSE',
            'entry_date' => '2026-12-31',
            'reference' => 'CLOSE-FY-' . $this->fiscalYear->id,
            'source_reference' => 'CLOSE-FY-' . $this->fiscalYear->id,
            'narration' => 'قيد إقفال مكرر',
        ]);
    }

    public function test_the_preview_screen_renders_with_its_blockers(): void
    {
        $this->configureClosingRule(null);
        $this->revenue(700);

        \Illuminate\Support\Facades\Gate::before(fn () => true);

        $response = $this->get(route('accounting.fiscal-years.closing', $this->fiscalYear->id));

        $response->assertOk();
        $response->assertSee('إقفال السنة المالية');
        $response->assertSee('الأرباح المحتجزة');
        $response->assertSee('تأكيد الإقفال');
    }

    public function test_closing_from_the_screen_posts_the_entry(): void
    {
        $this->configureClosingRule();
        $this->revenue(900);
        $this->expense(200);

        $response = $this->post(route('accounting.fiscal-years.closing.store', $this->fiscalYear->id));

        $response->assertRedirect(route('accounting.fiscal-years.index'));
        $this->assertSame(1, JournalEntry::where('entry_type', JournalEntryType::CLOSING->value)->count());
        $this->assertSame('closed', $this->fiscalYear->fresh()->status);
    }
}
