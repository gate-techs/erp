<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Exceptions\PostingRuleException;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\RecurringEntry;

/**
 * Generates the journal entry of a recurring template for one period.
 *
 * Accounts come from the routing rule when the template names one, otherwise
 * from the template itself. A period is generated once: the entry carries
 * source_reference = RECUR-<id>-<YYYY-MM>, which has a unique index.
 */
class RecurringEntryService
{
    public const STATE_READY = 'ready';
    public const STATE_POSTED = 'posted';
    public const STATE_SKIPPED = 'skipped';
    public const STATE_BLOCKED = 'blocked';

    public function __construct(
        protected PostingRuleService $postingRules,
        protected JournalEntryService $journalEntries
    ) {}

    /**
     * Templates that are due on the given date for one entity.
     */
    public function due(int $entityId, Carbon $date): Collection
    {
        return RecurringEntry::where('entity_id', $entityId)
            ->where('is_active', true)
            ->whereDate('start_date', '<=', $date->toDateString())
            ->where(function ($query) use ($date) {
                $query->whereNull('end_date')->orWhereDate('end_date', '>=', $date->toDateString());
            })
            ->where(function ($query) use ($date) {
                $query->whereNull('next_run_date')->orWhereDate('next_run_date', '<=', $date->toDateString());
            })
            ->orderBy('next_run_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * What a run would do, without writing anything.
     *
     * @return array<int, array<string, mixed>>
     */
    public function preview(int $entityId, Carbon $date): array
    {
        return $this->due($entityId, $date)->map(fn (RecurringEntry $entry) => $this->evaluate($entry, $date))->all();
    }

    public function evaluate(RecurringEntry $entry, Carbon $date): array
    {
        $runDate = $entry->next_run_date ?: $entry->start_date;
        $periodDate = $this->nextOccurrence($entry, $runDate, $date);
        $reference = $entry->periodKey($periodDate?->toDateString());

        if (!$periodDate) {
            return $this->result($entry, $reference, self::STATE_SKIPPED, null, __('التاريخ التالي خارج نطاق التكرار.'));
        }

        if ($existing = $this->existingEntry((int) $entry->entity_id, $reference)) {
            return $this->result($entry, $reference, self::STATE_POSTED, $existing, __('مُرحّلة بالفعل بالقيد :number.', ['number' => $existing->entry_number]));
        }

        if ((float) $entry->amount <= 0) {
            return $this->result($entry, $reference, self::STATE_BLOCKED, null, __('قيمة القيد المتكرر صفر، فلا يمكن ترحيله.'));
        }

        try {
            [$debitId, $creditId, $journalId] = $this->resolveAccounts($entry);
        } catch (PostingRuleException $e) {
            return $this->result($entry, $reference, self::STATE_BLOCKED, null, $e->getMessage());
        } catch (\RuntimeException $e) {
            return $this->result($entry, $reference, self::STATE_BLOCKED, null, $e->getMessage());
        }

        return $this->result($entry, $reference, self::STATE_READY, null, null, [
            'entry_date' => $periodDate->toDateString(),
            'debit_account_id' => $debitId,
            'credit_account_id' => $creditId,
            'journal_id' => $journalId,
        ]);
    }

    /**
     * Post every due template for the date.
     *
     * @return array<int, array<string, mixed>>
     */
    public function run(int $entityId, Carbon $date, bool $dryRun = false, ?int $userId = null): array
    {
        $results = [];

        foreach ($this->due($entityId, $date) as $entry) {
            $evaluation = $this->evaluate($entry, $date);

            if ($dryRun || $evaluation['state'] !== self::STATE_READY) {
                $results[] = $evaluation;
                continue;
            }

            try {
                $posted = $this->post($entry, $date, $userId);
                $results[] = $posted;
            } catch (\Throwable $e) {
                $results[] = $this->result($entry, $evaluation['reference'], self::STATE_BLOCKED, null, $e->getMessage());
            }
        }

        return $results;
    }

    public function post(RecurringEntry $entry, Carbon $date, ?int $userId = null): array
    {
        $evaluation = $this->evaluate($entry, $date);

        if ($evaluation['state'] === self::STATE_BLOCKED) {
            throw new \RuntimeException((string) $evaluation['message']);
        }

        if ($evaluation['state'] !== self::STATE_READY) {
            return $evaluation;
        }

        $amount = round((float) $entry->amount, 4);
        $narration = $entry->narration ?: $entry->name;

        $journalEntry = $this->journalEntries->create([
            'entity_id' => (int) $entry->entity_id,
            'journal_id' => (int) $evaluation['journal_id'],
            'entry_date' => $evaluation['entry_date'],
            'accounting_date' => $evaluation['entry_date'],
            'reference' => $evaluation['reference'],
            'source_reference' => $evaluation['reference'],
            'entry_type' => JournalEntryType::MANUAL->value,
            'narration' => $narration,
            'currency' => $entry->currency,
            'post_immediately' => (bool) $entry->auto_post,
        ], [
            [
                'account_id' => (int) $evaluation['debit_account_id'],
                'description' => $narration,
                'debit' => $amount,
                'credit' => 0,
                'line_order' => 1,
            ],
            [
                'account_id' => (int) $evaluation['credit_account_id'],
                'description' => $narration,
                'credit' => $amount,
                'debit' => 0,
                'line_order' => 2,
            ],
        ], $userId);

        $entry->update([
            'last_run_at' => now(),
            'next_run_date' => $this->advance($entry, Carbon::parse($evaluation['entry_date'])),
        ]);

        $evaluation['state'] = self::STATE_POSTED;
        $evaluation['entry'] = $journalEntry;

        return $evaluation;
    }

    //--------------------------------------------------

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    protected function resolveAccounts(RecurringEntry $entry): array
    {
        if ($entry->rule_key) {
            $rule = $this->postingRules->requireRule((int) $entry->entity_id, $entry->rule_key);

            return [(int) $rule->debit_account_id, (int) $rule->credit_account_id, (int) $rule->journal_id];
        }

        $missing = [];
        if (!$entry->debit_account_id) {
            $missing[] = __('الحساب المدين');
        }
        if (!$entry->credit_account_id) {
            $missing[] = __('الحساب الدائن');
        }
        if (!$entry->journal_id) {
            $missing[] = __('دفتر اليومية');
        }

        if (!empty($missing)) {
            throw new \RuntimeException(__('القيد المتكرر «:name» غير مكتمل: لم يُحدد :parts.', [
                'name' => $entry->name,
                'parts' => implode(' و', $missing),
            ]));
        }

        return [(int) $entry->debit_account_id, (int) $entry->credit_account_id, (int) $entry->journal_id];
    }

    /**
     * The date this template should be generated for, or null when it is out of
     * range. A template whose next run is before its start date starts there.
     */
    protected function nextOccurrence(RecurringEntry $entry, ?Carbon $from, Carbon $limit): ?Carbon
    {
        $start = $entry->start_date ? $entry->start_date->copy() : $limit->copy();
        $candidate = $from ? $from->copy() : $start->copy();

        if ($candidate->lt($start)) {
            $candidate = $start->copy();
        }

        if ($entry->end_date && $candidate->gt($entry->end_date)) {
            return null;
        }

        if ($candidate->gt($limit)) {
            return null;
        }

        return $candidate;
    }

    protected function advance(RecurringEntry $entry, Carbon $current): Carbon
    {
        $next = $current->copy()->addMonthNoOverflow();
        $day = max(1, min(28, (int) ($entry->day_of_month ?: $current->day)));
        $next = $next->day(min($day, $next->daysInMonth));

        return $next;
    }

    protected function existingEntry(int $entityId, string $reference): ?JournalEntry
    {
        return JournalEntry::where('entity_id', $entityId)
            ->where('source_reference', $reference)
            ->first();
    }

    protected function result(RecurringEntry $entry, string $reference, string $state, ?JournalEntry $journalEntry, ?string $message, array $extra = []): array
    {
        return array_merge([
            'id' => (int) $entry->id,
            'name' => $entry->name,
            'reference' => $reference,
            'state' => $state,
            'amount' => round((float) $entry->amount, 3),
            'message' => $message,
            'entry' => $journalEntry,
            'entry_date' => null,
            'journal_id' => null,
            'debit_account_id' => null,
            'credit_account_id' => null,
        ], $extra);
    }
}
