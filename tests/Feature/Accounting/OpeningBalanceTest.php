<?php

namespace Tests\Feature\Accounting;

use Illuminate\Validation\ValidationException;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Models\LockDate;
use Modules\Accounting\Models\LockException;
use Modules\Accounting\Services\OpeningBalanceService;

class OpeningBalanceTest extends AccountingTestCase
{
    protected function service(): OpeningBalanceService
    {
        return app(OpeningBalanceService::class);
    }

    protected function lines(): array
    {
        return [
            ['account_id' => $this->accounts['cash']->id, 'debit' => 50000, 'credit' => 0, 'notes' => 'رصيد الصندوق الافتتاحي'],
            ['account_id' => $this->accounts['capital']->id, 'debit' => 0, 'credit' => 50000, 'notes' => 'رأس المال الافتتاحي'],
        ];
    }

    protected function header(): array
    {
        return [
            'entity_id' => $this->entity->id,
            'fiscal_year_id' => $this->fiscalYear->id,
            'entry_date' => '2026-01-01',
            'narration' => 'الأرصدة الافتتاحية',
        ];
    }

    public function test_it_saves_a_draft_opening_entry_with_lines_and_notes(): void
    {
        $entry = $this->service()->save($this->header(), $this->lines());

        $this->assertSame(JournalEntryType::OPENING, $entry->entry_type);
        $this->assertSame(JournalEntryStatus::DRAFT, $entry->status);
        $this->assertCount(2, $entry->lines);
        $this->assertEqualsWithDelta(50000.0, (float) $entry->total_debit, 0.0001);

        $notes = $entry->lines()->pluck('description')->all();
        $this->assertContains('رصيد الصندوق الافتتاحي', $notes);
    }

    public function test_the_opening_balance_screen_reads_back_the_notes_and_totals(): void
    {
        $this->service()->save($this->header(), $this->lines());

        $data = $this->service()->getOpeningBalanceData($this->entity->id, $this->fiscalYear->id);

        $this->assertTrue($data['totals']['is_balanced']);
        $this->assertEqualsWithDelta(50000.0, $data['totals']['total_debit'], 0.0001);
        $this->assertSame('رصيد الصندوق الافتتاحي', $data['linesByAccount'][$this->accounts['cash']->id]['notes']);
    }

    public function test_it_refuses_to_post_an_unbalanced_opening_entry(): void
    {
        $lines = [
            ['account_id' => $this->accounts['cash']->id, 'debit' => 50000, 'credit' => 0],
            ['account_id' => $this->accounts['capital']->id, 'debit' => 0, 'credit' => 40000],
        ];

        $this->expectException(ValidationException::class);
        $this->service()->save($this->header(), $lines, true);
    }

    public function test_it_posts_a_balanced_opening_entry(): void
    {
        $entry = $this->service()->save($this->header(), $this->lines(), true);

        $this->assertSame(JournalEntryStatus::POSTED, $entry->status);
        $this->assertNotNull($entry->posted_at);
    }

    public function test_reopening_a_posted_opening_entry_returns_it_to_draft(): void
    {
        $this->service()->save($this->header(), $this->lines(), true);

        $entry = $this->service()->reopen($this->entity->id, $this->fiscalYear->id);

        $this->assertSame(JournalEntryStatus::DRAFT, $entry->status);
        $this->assertNull($entry->posted_at);
    }

    public function test_a_posted_opening_entry_cannot_be_overwritten_without_reopening(): void
    {
        $this->service()->save($this->header(), $this->lines(), true);

        $changed = [
            ['account_id' => $this->accounts['cash']->id, 'debit' => 999, 'credit' => 0],
            ['account_id' => $this->accounts['capital']->id, 'debit' => 0, 'credit' => 999],
        ];

        $this->expectException(ValidationException::class);
        $this->service()->save($this->header(), $changed);
    }

    public function test_saving_opening_balances_with_a_fiscal_year_lock_and_an_exception_works(): void
    {
        LockDate::create([
            'entity_id' => $this->entity->id,
            'fiscal_year_lock_date' => '2026-06-30',
            'updated_by' => $this->user->id,
        ]);

        LockException::create([
            'entity_id' => $this->entity->id,
            'user_id' => $this->user->id,
            'lock_type' => LockException::TYPE_FISCAL_YEAR,
            'valid_from' => now()->subDay(),
            'valid_until' => now()->addDay(),
            'reason' => 'إدخال أرصدة افتتاحية',
            'created_by' => $this->user->id,
        ]);

        $entry = $this->service()->save($this->header(), $this->lines());

        $this->assertNotNull($entry->id);
    }

    public function test_saving_opening_balances_without_an_exception_is_blocked_by_the_lock(): void
    {
        LockDate::create([
            'entity_id' => $this->entity->id,
            'fiscal_year_lock_date' => '2026-06-30',
            'updated_by' => $this->user->id,
        ]);

        $this->expectException(ValidationException::class);
        $this->service()->save($this->header(), $this->lines());
    }
}
