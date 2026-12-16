<?php

namespace Tests\Feature\Accounting;

use Illuminate\Support\Facades\Gate;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\PostingRule;
use Modules\Accounting\Models\RecurringEntry;
use Modules\Accounting\Services\PostingRuleService;
use Modules\Accounting\Services\RecurringEntryService;
use Spatie\Permission\Middleware\PermissionMiddleware;

/**
 * Recurring entries: one entry per month from a template, accounts from the
 * routing rule (or from the template), never twice for the same month.
 */
class RecurringEntryTest extends AccountingTestCase
{
    protected RecurringEntryService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(PermissionMiddleware::class);
        $this->user->forceFill(['email_verified_at' => now()])->save();

        $this->service = app(RecurringEntryService::class);
    }

    protected function makeEntry(array $overrides = []): RecurringEntry
    {
        return RecurringEntry::create(array_merge([
            'entity_id' => $this->entity->id,
            'name' => 'إيجار المقر',
            'narration' => 'إيجار شهري',
            'debit_account_id' => $this->accounts['expense']->id,
            'credit_account_id' => $this->accounts['bank']->id,
            'journal_id' => $this->journal->id,
            'amount' => 350,
            'start_date' => '2026-01-01',
            'day_of_month' => 1,
            'next_run_date' => '2026-03-01',
            'auto_post' => true,
            'is_active' => true,
            'created_by' => $this->user->id,
        ], $overrides));
    }

    public function test_a_due_template_generates_one_entry_and_advances_its_date(): void
    {
        $entry = $this->makeEntry();

        $results = $this->service->run($this->entity->id, \Carbon\Carbon::parse('2026-03-05'), false, $this->user->id);

        $this->assertCount(1, $results);
        $this->assertSame(RecurringEntryService::STATE_POSTED, $results[0]['state']);

        $journalEntry = $results[0]['entry']->fresh();
        $this->assertSame('RECUR-' . $entry->id . '-2026-03', $journalEntry->source_reference);
        $this->assertTrue($journalEntry->isPosted());
        $this->assertEqualsWithDelta(350.0, (float) $journalEntry->total_debit, 0.001);

        $entry->refresh();
        $this->assertSame('2026-04-01', $entry->next_run_date->toDateString());
        $this->assertNotNull($entry->last_run_at);
    }

    public function test_the_same_month_is_never_generated_twice(): void
    {
        $entry = $this->makeEntry();

        $this->service->run($this->entity->id, \Carbon\Carbon::parse('2026-03-05'), false, $this->user->id);

        // Put the run date back to the same period and run again.
        RecurringEntry::where('id', $entry->id)->update(['next_run_date' => '2026-03-01']);
        $this->assertSame('2026-03-01', RecurringEntry::find($entry->id)->next_run_date->toDateString());

        $results = $this->service->run($this->entity->id, \Carbon\Carbon::parse('2026-03-20'), false, $this->user->id);

        $this->assertSame(RecurringEntryService::STATE_POSTED, $results[0]['state']);
        $this->assertStringContainsString('مُرحّلة بالفعل', (string) $results[0]['message']);
        $this->assertSame(1, JournalEntry::count());
    }

    public function test_a_stopped_template_is_skipped(): void
    {
        $this->makeEntry(['is_active' => false]);

        $results = $this->service->run($this->entity->id, \Carbon\Carbon::parse('2026-03-05'), false, $this->user->id);

        $this->assertCount(0, $results);
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_a_template_outside_its_date_range_is_not_generated(): void
    {
        $this->makeEntry(['end_date' => '2026-02-28', 'next_run_date' => '2026-03-01']);

        $results = $this->service->run($this->entity->id, \Carbon\Carbon::parse('2026-03-05'), false, $this->user->id);

        $this->assertSame(0, JournalEntry::count());
    }

    public function test_accounts_can_come_from_a_routing_rule(): void
    {
        app(PostingRuleService::class)->ensureDefaultRulesForEntity($this->entity->id);

        $rule = PostingRule::where('entity_id', $this->entity->id)
            ->where('rule_key', PostingRuleService::RULE_SUPPLIER_PAYMENT)
            ->firstOrFail();
        $rule->update([
            'debit_account_id' => $this->accounts['ap']->id,
            'credit_account_id' => $this->accounts['cash']->id,
            'journal_id' => $this->journal->id,
            'is_active' => true,
        ]);

        $entry = $this->makeEntry([
            'rule_key' => PostingRuleService::RULE_SUPPLIER_PAYMENT,
            'debit_account_id' => null,
            'credit_account_id' => null,
        ]);

        $results = $this->service->run($this->entity->id, \Carbon\Carbon::parse('2026-03-05'), false, $this->user->id);
        $journalEntry = $results[0]['entry']->fresh();

        $lines = $journalEntry->lines()->get()->keyBy('account_id');
        $this->assertTrue($lines->has($this->accounts['ap']->id));
        $this->assertTrue($lines->has($this->accounts['cash']->id));
        $this->assertSame(PostingRuleService::RULE_SUPPLIER_PAYMENT, $entry->rule_key);
    }

    public function test_a_rule_that_needs_setup_blocks_the_template_with_a_message(): void
    {
        app(PostingRuleService::class)->ensureDefaultRulesForEntity($this->entity->id);

        $this->makeEntry(['rule_key' => PostingRuleService::RULE_STUDENT_FEE_FULL]);

        $results = $this->service->run($this->entity->id, \Carbon\Carbon::parse('2026-03-05'), false, $this->user->id);

        $this->assertSame(RecurringEntryService::STATE_BLOCKED, $results[0]['state']);
        $this->assertStringContainsString('سداد رسوم دراسية كاملة', (string) $results[0]['message']);
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_a_template_without_accounts_is_blocked(): void
    {
        $this->makeEntry(['debit_account_id' => null]);

        $results = $this->service->run($this->entity->id, \Carbon\Carbon::parse('2026-03-05'), false, $this->user->id);

        $this->assertSame(RecurringEntryService::STATE_BLOCKED, $results[0]['state']);
        $this->assertStringContainsString('الحساب المدين', (string) $results[0]['message']);
    }

    public function test_the_command_dry_run_writes_nothing_and_the_real_run_posts(): void
    {
        $this->makeEntry();

        $this->artisan('accounting:post-recurring-entries', [
            '--entity' => $this->entity->id,
            '--date' => '2026-03-05',
            '--dry-run' => true,
        ])->assertExitCode(0);

        $this->assertSame(0, JournalEntry::count());

        $this->artisan('accounting:post-recurring-entries', [
            '--entity' => $this->entity->id,
            '--date' => '2026-03-05',
        ])->assertExitCode(0);

        $this->assertSame(1, JournalEntry::count());
    }

    public function test_the_screen_lists_templates_and_saves_a_new_one(): void
    {
        Gate::before(fn () => true);

        $this->makeEntry();

        $this->get(route('accounting.recurring-entries.index'))
            ->assertOk()
            ->assertSee('القيود المتكررة')
            ->assertSee('إيجار المقر');

        $this->post(route('accounting.recurring-entries.store', $this->entity->id), [
            'name' => 'اشتراك برنامج',
            'amount' => 120,
            'debit_account_id' => $this->accounts['expense']->id,
            'credit_account_id' => $this->accounts['bank']->id,
            'journal_id' => $this->journal->id,
            'start_date' => '2026-04-01',
            'day_of_month' => 1,
            'auto_post' => 1,
            'is_active' => 1,
        ])->assertRedirect();

        $this->assertSame(2, RecurringEntry::count());
    }

    public function test_a_template_can_be_stopped_and_restarted_from_the_screen(): void
    {
        Gate::before(fn () => true);

        $entry = $this->makeEntry();

        $this->post(route('accounting.recurring-entries.toggle', ['entityId' => $this->entity->id, 'id' => $entry->id]))
            ->assertRedirect();

        $this->assertFalse($entry->fresh()->is_active);

        $this->post(route('accounting.recurring-entries.toggle', ['entityId' => $this->entity->id, 'id' => $entry->id]))
            ->assertRedirect();

        $this->assertTrue($entry->fresh()->is_active);
    }
}
