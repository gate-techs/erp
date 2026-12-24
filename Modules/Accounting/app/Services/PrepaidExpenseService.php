<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\PrepaidSchedule;
use Modules\Accounting\Models\PrepaidScheduleLine;

/**
 * Prepaid expense amortization (إطفاء المصروفات المقدمة).
 *
 * A schedule spreads a prepaid amount in equal monthly installments between a
 * start and an end date. Each installment is dated at the end of its month
 * (or the end date for the last one) and posts immediately:
 *     Dr expense account / Cr prepaid account.
 * Installments are rounded to 3 decimals (KWD fils); the last one absorbs the
 * rounding so the schedule always sums exactly to the total.
 *
 * Every installment journal entry carries source_reference
 * PREPAID-<scheduleId>-<seq> (unique per entity), so re-running never posts a
 * month twice.
 */
class PrepaidExpenseService
{
    public function __construct(
        protected JournalEntryService $journalEntries
    ) {}

    /**
     * Equal monthly installments for an amount between two dates.
     *
     * $timing:
     *  - 'start': each installment is dated on the start day of its month
     *             (start 2026-12-01 → 2026-12-01, 2027-01-01, ...)
     *  - 'end':   each installment is dated at the end of its month
     *
     * In both cases an installment never goes past the end date.
     *
     * @return array<int, array{seq: int, period_date: string, amount: float}>
     */
    public function buildInstallments(float $total, Carbon $start, Carbon $end, string $timing = 'start'): array
    {
        $start = $start->copy()->startOfDay();
        $end = $end->copy()->startOfDay();

        if ($end->lt($start)) {
            return [];
        }

        $months = $timing === 'end'
            ? $this->monthsBetween($start, $end)
            : $this->periodsFromStart($start, $end);
        $base = round($total / $months, 3);
        $rows = [];
        $allocated = 0.0;

        for ($i = 1; $i <= $months; $i++) {
            $candidate = $timing === 'end'
                ? $start->copy()->startOfMonth()->addMonthsNoOverflow($i - 1)->endOfMonth()->startOfDay()
                : $start->copy()->addMonthsNoOverflow($i - 1)->startOfDay();
            $periodDate = $candidate->gt($end) ? $end->copy() : $candidate;
            $amount = $i < $months ? $base : round($total - $allocated, 3);
            $allocated = round($allocated + $amount, 3);

            $rows[] = [
                'seq' => $i,
                'period_date' => $periodDate->toDateString(),
                'amount' => $amount,
            ];
        }

        return $rows;
    }

    public function monthsBetween(Carbon $start, Carbon $end): int
    {
        return (($end->year - $start->year) * 12) + ($end->month - $start->month) + 1;
    }

    /**
     * Number of monthly periods counted from the start day:
     * 2026-01-16 → 2026-04-15 = 3 (16/1, 16/2, 16/3), 2026-12-01 → 2027-01-24 = 2.
     */
    public function periodsFromStart(Carbon $start, Carbon $end): int
    {
        $count = 0;
        while ($start->copy()->addMonthsNoOverflow($count)->lte($end)) {
            $count++;
        }

        return max(1, $count);
    }

    /**
     * Create the schedule with its installments, then post every month that is
     * already due (so a schedule that starts in the past catches up at once).
     *
     * @return array{schedule: PrepaidSchedule, results: array}
     */
    public function create(array $data, ?int $userId = null): array
    {
        $userId = $userId ?? auth()->id();
        $start = Carbon::parse($data['start_date']);
        $end = Carbon::parse($data['end_date']);
        $total = round((float) $data['total_amount'], 3);
        $timing = ($data['posting_timing'] ?? 'start') === 'end' ? 'end' : 'start';
        $installments = $this->buildInstallments($total, $start, $end, $timing);

        if (empty($installments) || $total <= 0) {
            throw ValidationException::withMessages([
                'end_date' => [__('تاريخ النهاية لازم يكون بعد تاريخ البداية، والمبلغ أكبر من صفر.')],
            ]);
        }

        if ((int) $data['prepaid_account_id'] === (int) $data['expense_account_id']) {
            throw ValidationException::withMessages([
                'expense_account_id' => [__('حساب المصروف لازم يكون مختلف عن حساب المصروفات المقدمة.')],
            ]);
        }

        $schedule = DB::transaction(function () use ($data, $userId, $start, $end, $total, $installments) {
            $schedule = PrepaidSchedule::create([
                'entity_id' => (int) $data['entity_id'],
                'name' => $data['name'],
                'prepaid_account_id' => (int) $data['prepaid_account_id'],
                'expense_account_id' => (int) $data['expense_account_id'],
                'journal_id' => (int) $data['journal_id'],
                'cost_center_id' => !empty($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                'source_journal_entry_id' => !empty($data['source_journal_entry_id']) ? (int) $data['source_journal_entry_id'] : null,
                'total_amount' => $total,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'months' => count($installments),
                'status' => PrepaidSchedule::STATUS_ACTIVE,
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            foreach ($installments as $row) {
                $schedule->lines()->create($row);
            }

            return $schedule;
        });

        $results = $this->postDue($schedule, now(), $userId);

        return ['schedule' => $schedule->fresh(['lines']), 'results' => $results];
    }

    /**
     * Post every unposted installment of a schedule dated on or before $asOf.
     *
     * @return array<int, array{seq: int, state: string, message: ?string, entry: ?JournalEntry}>
     */
    public function postDue(PrepaidSchedule $schedule, Carbon $asOf, ?int $userId = null): array
    {
        if ($schedule->status !== PrepaidSchedule::STATUS_ACTIVE) {
            return [];
        }

        $results = [];
        $due = $schedule->lines()
            ->whereNull('journal_entry_id')
            ->whereDate('period_date', '<=', $asOf->toDateString())
            ->orderBy('seq')
            ->get();

        foreach ($due as $line) {
            try {
                $entry = $this->postInstallment($schedule, $line, $userId);
                $results[] = ['seq' => $line->seq, 'state' => 'posted', 'message' => null, 'entry' => $entry];
            } catch (ValidationException $e) {
                $results[] = ['seq' => $line->seq, 'state' => 'blocked', 'message' => collect($e->errors())->flatten()->first(), 'entry' => null];
                break; // keep months in order: do not post a later month before an earlier one
            } catch (\Throwable $e) {
                $results[] = ['seq' => $line->seq, 'state' => 'blocked', 'message' => $e->getMessage(), 'entry' => null];
                break;
            }
        }

        $this->refreshStatus($schedule);

        return $results;
    }

    /**
     * Post the due installments of every active schedule (daily cron).
     *
     * @return array<int, array{schedule: PrepaidSchedule, results: array}>
     */
    public function runDue(Carbon $asOf, ?int $entityId = null, ?int $userId = null): array
    {
        $schedules = PrepaidSchedule::where('status', PrepaidSchedule::STATUS_ACTIVE)
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->whereHas('lines', fn ($q) => $q->whereNull('journal_entry_id')->whereDate('period_date', '<=', $asOf->toDateString()))
            ->orderBy('id')
            ->get();

        $out = [];
        foreach ($schedules as $schedule) {
            $out[] = ['schedule' => $schedule, 'results' => $this->postDue($schedule, $asOf, $userId)];
        }

        return $out;
    }

    /**
     * Close a schedule early: the whole remaining balance is expensed in one
     * entry on $date, and the remaining installments are linked to it.
     */
    public function closeEarly(PrepaidSchedule $schedule, Carbon $date, ?int $userId = null): ?JournalEntry
    {
        if ($schedule->status !== PrepaidSchedule::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['status' => [__('الجدولة دي مش نشطة.')]]);
        }

        // Months already due are posted in their own months first.
        $this->postDue($schedule, $date, $userId);
        $schedule->refresh();

        if ($schedule->status !== PrepaidSchedule::STATUS_ACTIVE) {
            return null; // the catch-up finished it
        }

        $remaining = $schedule->lines()->whereNull('journal_entry_id')->orderBy('seq')->get();
        $amount = round((float) $remaining->sum('amount'), 3);

        return DB::transaction(function () use ($schedule, $remaining, $amount, $date, $userId) {
            $entry = $this->createEntry(
                $schedule,
                'PREPAID-' . $schedule->id . '-CLOSE',
                $date,
                $amount,
                __('إقفال مبكر لمصروف مقدم: :name', ['name' => $schedule->name]),
                $userId
            );

            PrepaidScheduleLine::whereIn('id', $remaining->pluck('id'))->update([
                'journal_entry_id' => $entry->id,
                'posted_at' => now(),
            ]);

            $schedule->update([
                'status' => PrepaidSchedule::STATUS_CLOSED,
                'closed_at' => $date->toDateString(),
                'updated_by' => $userId,
            ]);

            return $entry;
        });
    }

    public function delete(PrepaidSchedule $schedule): void
    {
        if ($schedule->lines()->whereNotNull('journal_entry_id')->exists()) {
            throw ValidationException::withMessages([
                'schedule' => [__('مينفعش تمسح جدولة اترحّل منها أقساط. استخدم الإقفال المبكر أو اعكس القيود الأول.')],
            ]);
        }

        $schedule->delete();
    }

    //--------------------------------------------------

    protected function postInstallment(PrepaidSchedule $schedule, PrepaidScheduleLine $line, ?int $userId): JournalEntry
    {
        $reference = 'PREPAID-' . $schedule->id . '-' . $line->seq;

        return DB::transaction(function () use ($schedule, $line, $reference, $userId) {
            $entry = JournalEntry::where('entity_id', $schedule->entity_id)->where('source_reference', $reference)->first()
                ?? $this->createEntry(
                    $schedule,
                    $reference,
                    $line->period_date,
                    round((float) $line->amount, 3),
                    __('إطفاء مصروف مقدم: :name — قسط :seq من :months (:month)', [
                        'name' => $schedule->name,
                        'seq' => $line->seq,
                        'months' => $schedule->months,
                        'month' => $line->period_date->format('m/Y'),
                    ]),
                    $userId
                );

            $line->update(['journal_entry_id' => $entry->id, 'posted_at' => now()]);

            return $entry;
        });
    }

    protected function createEntry(PrepaidSchedule $schedule, string $reference, Carbon $date, float $amount, string $narration, ?int $userId): JournalEntry
    {
        return $this->journalEntries->create([
            'entity_id' => (int) $schedule->entity_id,
            'journal_id' => (int) $schedule->journal_id,
            'entry_date' => $date->toDateString(),
            'accounting_date' => $date->toDateString(),
            'reference' => $reference,
            'source_reference' => $reference,
            'entry_type' => JournalEntryType::MANUAL->value,
            'narration' => $narration,
            'post_immediately' => true,
        ], [
            [
                'account_id' => (int) $schedule->expense_account_id,
                'cost_center_id' => $schedule->cost_center_id,
                'description' => $narration,
                'debit' => $amount,
                'credit' => 0,
                'line_order' => 1,
            ],
            [
                'account_id' => (int) $schedule->prepaid_account_id,
                'description' => $narration,
                'debit' => 0,
                'credit' => $amount,
                'line_order' => 2,
            ],
        ], $userId);
    }

    protected function refreshStatus(PrepaidSchedule $schedule): void
    {
        $schedule->refresh();

        if ($schedule->status === PrepaidSchedule::STATUS_ACTIVE
            && !$schedule->lines()->whereNull('journal_entry_id')->exists()) {
            $schedule->update(['status' => PrepaidSchedule::STATUS_COMPLETED]);
        }
    }
}
