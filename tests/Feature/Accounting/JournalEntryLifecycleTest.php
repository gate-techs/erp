<?php

namespace Tests\Feature\Accounting;

use Illuminate\Validation\ValidationException;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\LockDate;
use Modules\Accounting\Models\LockException;
use Modules\Accounting\Services\JournalEntryService;

class JournalEntryLifecycleTest extends AccountingTestCase
{
    protected function service(): JournalEntryService
    {
        return app(JournalEntryService::class);
    }

    protected function createEntry(array $lines, array $overrides = []): JournalEntry
    {
        return $this->service()->create(
            $this->entryPayload($lines, $overrides),
            $lines,
            $this->user->id
        );
    }

    //==================================================================
    // Creation & numbering
    //==================================================================

    public function test_it_creates_a_balanced_draft_entry_with_generated_number_and_fiscal_year(): void
    {
        $lines = [$this->debit($this->accounts['cash'], 500), $this->credit($this->accounts['capital'], 500)];

        $entry = $this->createEntry($lines);

        $this->assertSame(JournalEntryStatus::DRAFT, $entry->status);
        $this->assertSame('JV/2026/00001', $entry->entry_number);
        $this->assertSame($this->fiscalYear->id, $entry->fiscal_year_id);
        $this->assertSame('KWD', $entry->currency);
        $this->assertEqualsWithDelta(500.0, (float) $entry->total_debit, 0.0001);
        $this->assertEqualsWithDelta(500.0, (float) $entry->total_credit, 0.0001);
        $this->assertTrue($entry->is_balanced);
        $this->assertCount(2, $entry->lines);
        $this->assertSame('2026-03-01', $entry->entry_date->toDateString());
        $this->assertSame('2026-03-01', $entry->accounting_date->toDateString());
    }

    public function test_entry_numbers_are_sequential_and_unique(): void
    {
        $first = $this->createEntry([$this->debit($this->accounts['cash'], 10), $this->credit($this->accounts['capital'], 10)]);
        $second = $this->createEntry([$this->debit($this->accounts['cash'], 20), $this->credit($this->accounts['capital'], 20)]);

        $this->assertSame('JV/2026/00001', $first->entry_number);
        $this->assertSame('JV/2026/00002', $second->entry_number);
        $this->assertSame(3, (int) $this->journal->fresh()->sequence_number_next);
    }

    public function test_it_can_post_immediately_on_creation(): void
    {
        $lines = [$this->debit($this->accounts['cash'], 750), $this->credit($this->accounts['revenue'], 750)];

        $entry = $this->createEntry($lines, ['post_immediately' => true]);

        $this->assertSame(JournalEntryStatus::POSTED, $entry->status);
        $this->assertNotNull($entry->posted_at);
        $this->assertSame($this->user->id, $entry->posted_by);
    }

    //==================================================================
    // Double entry validation
    //==================================================================

    public function test_it_rejects_an_unbalanced_entry(): void
    {
        $lines = [$this->debit($this->accounts['cash'], 100), $this->credit($this->accounts['capital'], 90)];

        $this->expectException(ValidationException::class);
        $this->createEntry($lines);
    }

    public function test_it_rejects_an_entry_with_a_single_line(): void
    {
        $this->expectException(ValidationException::class);
        $this->createEntry([$this->debit($this->accounts['cash'], 100)]);
    }

    public function test_it_rejects_a_line_with_both_debit_and_credit(): void
    {
        $lines = [
            ['account_id' => $this->accounts['cash']->id, 'debit' => 100, 'credit' => 100],
            $this->credit($this->accounts['capital'], 100),
        ];

        $this->expectException(ValidationException::class);
        $this->createEntry($lines);
    }

    public function test_it_rejects_negative_amounts(): void
    {
        $lines = [
            ['account_id' => $this->accounts['cash']->id, 'debit' => -100, 'credit' => 0],
            ['account_id' => $this->accounts['capital']->id, 'debit' => 0, 'credit' => -100],
        ];

        $this->expectException(ValidationException::class);
        $this->createEntry($lines);
    }

    public function test_it_rejects_zero_amount_lines(): void
    {
        $lines = [
            ['account_id' => $this->accounts['cash']->id, 'debit' => 0, 'credit' => 0],
            $this->credit($this->accounts['capital'], 100),
        ];

        $this->expectException(ValidationException::class);
        $this->createEntry($lines);
    }

    public function test_it_rejects_group_accounts(): void
    {
        $group = $this->makeAccount('1101', \Modules\Accounting\Enums\AccountType::ASSET, 'نقد وما يعادله');
        $group->update(['is_group' => true, 'allow_posting' => false]);

        $lines = [$this->debit($group, 100), $this->credit($this->accounts['capital'], 100)];

        $this->expectException(ValidationException::class);
        $this->createEntry($lines);
    }

    public function test_it_rejects_inactive_accounts(): void
    {
        $this->accounts['expense']->update(['is_active' => false]);

        $lines = [$this->debit($this->accounts['expense'], 100), $this->credit($this->accounts['cash'], 100)];

        $this->expectException(ValidationException::class);
        $this->createEntry($lines);
    }

    public function test_it_rejects_accounts_from_another_entity(): void
    {
        $otherEntity = \Modules\Accounting\Models\Entity::create([
            'code' => 'ENT-OTHER', 'type' => 'nursery', 'currency' => 'KWD', 'status' => 'active',
        ]);
        $foreign = \Modules\Accounting\Models\Account::create([
            'entity_id' => $otherEntity->id, 'code' => '11010101', 'account_type' => \Modules\Accounting\Enums\AccountType::ASSET,
            'normal_balance' => 'debit', 'is_group' => false, 'allow_posting' => true, 'is_active' => true,
        ]);

        $lines = [$this->debit($foreign, 100), $this->credit($this->accounts['capital'], 100)];

        $this->expectException(ValidationException::class);
        $this->createEntry($lines);
    }

    public function test_it_rejects_a_journal_belonging_to_another_entity(): void
    {
        $otherEntity = \Modules\Accounting\Models\Entity::create([
            'code' => 'ENT-OTHER2', 'type' => 'nursery', 'currency' => 'KWD', 'status' => 'active',
        ]);
        $foreignJournal = \Modules\Accounting\Models\Journal::create([
            'entity_id' => $otherEntity->id, 'code' => 'SJ', 'type' => \Modules\Accounting\Enums\JournalType::GENERAL,
            'is_active' => true, 'sequence_number_next' => 1,
        ]);

        $lines = [$this->debit($this->accounts['cash'], 100), $this->credit($this->accounts['capital'], 100)];

        $this->expectException(ValidationException::class);
        $this->createEntry($lines, ['journal_id' => $foreignJournal->id]);
    }

    public function test_it_rejects_an_inactive_journal(): void
    {
        $this->journal->update(['is_active' => false]);

        $lines = [$this->debit($this->accounts['cash'], 100), $this->credit($this->accounts['capital'], 100)];

        $this->expectException(ValidationException::class);
        $this->createEntry($lines);
    }

    //==================================================================
    // Posting rules
    //==================================================================

    public function test_posting_marks_the_entry_and_is_not_repeatable(): void
    {
        $entry = $this->createEntry([$this->debit($this->accounts['cash'], 300), $this->credit($this->accounts['revenue'], 300)]);

        $posted = $this->service()->post($entry->id, $this->user->id);
        $this->assertSame(JournalEntryStatus::POSTED, $posted->status);

        $this->expectException(ValidationException::class);
        $this->service()->post($entry->id, $this->user->id);
    }

    public function test_a_posted_entry_cannot_be_edited_or_deleted(): void
    {
        $entry = $this->postEntry();

        try {
            $this->service()->update($entry->id, ['narration' => 'تعديل'], [$this->debit($this->accounts['cash'], 5), $this->credit($this->accounts['capital'], 5)], $this->user->id);
            $this->fail('Posted entry was edited');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->expectException(ValidationException::class);
        $this->service()->delete($entry->id);
    }

    public function test_a_draft_can_be_updated_and_replaced_lines_are_recalculated(): void
    {
        $entry = $this->createEntry([$this->debit($this->accounts['cash'], 100), $this->credit($this->accounts['capital'], 100)]);

        $lines = [$this->debit($this->accounts['bank'], 250), $this->credit($this->accounts['revenue'], 250)];
        $updated = $this->service()->update($entry->id, $this->entryPayload($lines), $lines, $this->user->id);

        $this->assertEqualsWithDelta(250.0, (float) $updated->total_debit, 0.0001);
        $this->assertCount(2, $updated->lines);
        $this->assertSame($this->accounts['bank']->id, $updated->lines->first()->account_id);
    }

    public function test_a_draft_can_be_cancelled_but_a_posted_entry_cannot(): void
    {
        $draft = $this->createEntry([$this->debit($this->accounts['cash'], 100), $this->credit($this->accounts['capital'], 100)]);
        $cancelled = $this->service()->cancel($draft->id, $this->user->id);
        $this->assertSame(JournalEntryStatus::CANCELLED, $cancelled->status);

        $posted = $this->postEntry();

        $this->expectException(ValidationException::class);
        $this->service()->cancel($posted->id, $this->user->id);
    }

    public function test_a_draft_can_be_deleted(): void
    {
        $entry = $this->createEntry([$this->debit($this->accounts['cash'], 100), $this->credit($this->accounts['capital'], 100)]);

        $this->assertTrue($this->service()->delete($entry->id));
        $this->assertNull(JournalEntry::find($entry->id));
        $this->assertSame(0, JournalEntry::withTrashed()->whereKey($entry->id)->count() - 1);
    }

    //==================================================================
    // Reversal
    //==================================================================

    public function test_reversing_a_posted_entry_creates_an_inverted_posted_entry(): void
    {
        $entry = $this->postEntry(1000);

        $reversal = $this->service()->reverse($entry->id, ['entry_date' => '2026-04-05', 'reason' => 'قيد خاطئ'], $this->user->id);

        $this->assertSame(JournalEntryStatus::POSTED, $reversal->status);
        $this->assertTrue($reversal->is_reversal);
        $this->assertSame($entry->id, $reversal->reversed_entry_id);
        $this->assertSame('REV/' . $entry->entry_number, $reversal->reference);
        $this->assertSame('2026-04-05', $reversal->entry_date->toDateString());

        $originalDebit = (float) $entry->lines->firstWhere('debit', '>', 0)->debit;
        $reversalCredit = (float) $reversal->lines->firstWhere('credit', '>', 0)->credit;
        $this->assertEqualsWithDelta($originalDebit, $reversalCredit, 0.0001);

        $this->assertFalse($entry->fresh()->canBeReversed());
    }

    public function test_reversal_without_a_reason_still_works(): void
    {
        $entry = $this->postEntry();

        $reversal = $this->service()->reverse($entry->id, ['entry_date' => '2026-04-05'], $this->user->id);

        $this->assertStringContainsString($entry->entry_number, $reversal->narration);
    }

    public function test_a_reversal_entry_cannot_be_reversed_again(): void
    {
        $entry = $this->postEntry();
        $reversal = $this->service()->reverse($entry->id, ['entry_date' => '2026-04-05'], $this->user->id);

        $this->expectException(ValidationException::class);
        $this->service()->reverse($reversal->id, ['entry_date' => '2026-04-06'], $this->user->id);
    }

    public function test_a_draft_cannot_be_reversed(): void
    {
        $draft = $this->createEntry([$this->debit($this->accounts['cash'], 10), $this->credit($this->accounts['capital'], 10)]);

        $this->expectException(ValidationException::class);
        $this->service()->reverse($draft->id, ['entry_date' => '2026-04-05'], $this->user->id);
    }

    //==================================================================
    // Lock dates
    //==================================================================

    public function test_a_hard_lock_blocks_entries_on_or_before_the_lock_date(): void
    {
        LockDate::create([
            'entity_id' => $this->entity->id,
            'hard_lock_date' => '2026-02-28',
            'updated_by' => $this->user->id,
        ]);

        $lines = [$this->debit($this->accounts['cash'], 10), $this->credit($this->accounts['capital'], 10)];

        $this->expectException(ValidationException::class);
        $this->createEntry($lines, ['entry_date' => '2026-02-15']);
    }

    public function test_entries_after_the_hard_lock_date_are_allowed(): void
    {
        LockDate::create([
            'entity_id' => $this->entity->id,
            'hard_lock_date' => '2026-02-28',
            'updated_by' => $this->user->id,
        ]);

        $lines = [$this->debit($this->accounts['cash'], 10), $this->credit($this->accounts['capital'], 10)];
        $entry = $this->createEntry($lines, ['entry_date' => '2026-03-01']);

        $this->assertNotNull($entry->id);
    }

    public function test_the_fiscal_year_lock_can_be_bypassed_with_an_active_exception(): void
    {
        LockDate::create([
            'entity_id' => $this->entity->id,
            'fiscal_year_lock_date' => '2026-02-28',
            'updated_by' => $this->user->id,
        ]);

        LockException::create([
            'entity_id' => $this->entity->id,
            'user_id' => $this->user->id,
            'lock_type' => LockException::TYPE_FISCAL_YEAR,
            'valid_from' => now()->subDay(),
            'valid_until' => now()->addDay(),
            'reason' => 'تسوية مراجعة',
            'created_by' => $this->user->id,
        ]);

        $lines = [$this->debit($this->accounts['cash'], 10), $this->credit($this->accounts['capital'], 10)];
        $entry = $this->createEntry($lines, ['entry_date' => '2026-02-01']);

        $this->assertNotNull($entry->id);
    }

    public function test_a_revoked_exception_does_not_bypass_the_lock(): void
    {
        LockDate::create([
            'entity_id' => $this->entity->id,
            'fiscal_year_lock_date' => '2026-02-28',
            'updated_by' => $this->user->id,
        ]);

        LockException::create([
            'entity_id' => $this->entity->id,
            'user_id' => $this->user->id,
            'lock_type' => LockException::TYPE_FISCAL_YEAR,
            'valid_from' => now()->subDay(),
            'valid_until' => now()->addDay(),
            'reason' => 'تسوية مراجعة',
            'created_by' => $this->user->id,
            'revoked_at' => now(),
        ]);

        $lines = [$this->debit($this->accounts['cash'], 10), $this->credit($this->accounts['capital'], 10)];

        $this->expectException(ValidationException::class);
        $this->createEntry($lines, ['entry_date' => '2026-02-01']);
    }

    //==================================================================
    // Summary stats
    //==================================================================

    public function test_summary_stats_count_draft_and_posted_entries_separately(): void
    {
        $this->createEntry([$this->debit($this->accounts['cash'], 100), $this->credit($this->accounts['capital'], 100)]);
        $this->postEntry(500);

        $stats = $this->service()->getSummaryStats(['entity_id' => $this->entity->id]);

        $this->assertSame(2, $stats['total_count']);
        $this->assertSame(1, $stats['draft_count']);
        $this->assertSame(1, $stats['posted_count']);
        $this->assertEqualsWithDelta(500.0, $stats['total_amount'], 0.0001);
    }

    //==================================================================

    protected function postEntry(float $amount = 100): JournalEntry
    {
        $lines = [$this->debit($this->accounts['cash'], $amount), $this->credit($this->accounts['revenue'], $amount)];
        $entry = $this->createEntry($lines);

        return $this->service()->post($entry->id, $this->user->id);
    }
}
