<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Enums\JournalType;
use Modules\Accounting\Enums\RecognitionExecutionMode;
use Modules\Accounting\Enums\RecognitionMethod;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\DeferredRevenueRule;
use Modules\Accounting\Models\DeferredRevenueRun;
use Modules\Accounting\Models\Journal;
use Throwable;

class DeferredRevenueRecognitionService
{
    public function __construct(
        protected JournalEntryService $journalEntryService
    ) {}

    /**
     * Calculate the net available credit balance in the deferred revenue account
     * from posted journal entries up to the given date.
     */
    public function getAvailableDeferredBalance(DeferredRevenueRule $rule, ?Carbon $asOfDate = null): float
    {
        $date = ($asOfDate ?? now())->toDateString();

        $totals = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->where('je.entity_id', $rule->entity_id)
            ->where('je.status', JournalEntryStatus::POSTED->value)
            ->whereNull('je.deleted_at')
            ->where('jel.account_id', $rule->deferred_account_id)
            ->whereDate('je.accounting_date', '<=', $date)
            ->selectRaw('COALESCE(SUM(jel.credit), 0) as total_credit, COALESCE(SUM(jel.debit), 0) as total_debit')
            ->first();

        $net = round((float) ($totals->total_credit ?? 0) - (float) ($totals->total_debit ?? 0), 4);

        return $net > 0 ? $net : 0.0;
    }

    /**
     * Determine if a rule is scheduled to run on the given date.
     */
    public function isRuleDueOnDate(DeferredRevenueRule $rule, Carbon $date): bool
    {
        if (!$rule->is_active) {
            return false;
        }

        $targetDay = min(max(1, (int) $rule->recognition_day), $date->daysInMonth);

        if ($rule->recognition_method === RecognitionMethod::LUMP_SUM) {
            return $date->month === (int) $rule->recognition_month && $date->day === $targetDay;
        }

        // Monthly installments: check if date matches targetDay and falls within the active cycle window
        if ($date->day !== $targetDay) {
            return false;
        }

        return $this->resolveMonthlyCycleSlot($rule, $date) !== null;
    }

    /**
     * For a monthly rule, resolve which installment slot (1..N) a date falls into, or null if outside window.
     */
    public function resolveMonthlyCycleSlot(DeferredRevenueRule $rule, Carbon $date): ?array
    {
        $month = max(1, min(12, (int) $rule->recognition_month));
        $day = max(1, min(31, (int) $rule->recognition_day));
        $totalInstallments = max(1, (int) $rule->installment_months);

        foreach ([$date->year - 1, $date->year] as $startYear) {
            $cycleStart = Carbon::create($startYear, $month, 1)->startOfDay();
            for ($i = 0; $i < $totalInstallments; $i++) {
                $slotDate = $cycleStart->copy()->addMonthsNoOverflow($i);
                if ($slotDate->year === $date->year && $slotDate->month === $date->month) {
                    $slotDay = min($day, $slotDate->daysInMonth);
                    return [
                        'cycle_key' => sprintf('%d-%02d', $startYear, $month),
                        'installment_index' => $i + 1,
                        'total_installments' => $totalInstallments,
                        'scheduled_date' => $slotDate->copy()->day($slotDay),
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Build a preview of what recognizing this rule on $asOfDate would produce.
     */
    public function previewRule(DeferredRevenueRule $rule, ?Carbon $asOfDate = null): array
    {
        $date = ($asOfDate ?? now())->copy()->startOfDay();
        $availableBalance = $this->getAvailableDeferredBalance($rule, $date);

        $periodKey = $date->format('Y-m-d');
        $installmentIndex = 1;
        $totalInstallments = 1;
        $amount = $availableBalance;

        if ($rule->recognition_method === RecognitionMethod::MONTHLY) {
            $totalInstallments = max(1, (int) $rule->installment_months);
            $periodKey = $date->format('Y-m');
            $slot = $this->resolveMonthlyCycleSlot($rule, $date);

            if ($slot) {
                $installmentIndex = $slot['installment_index'];
                $remainingInstallments = max(1, $totalInstallments - $installmentIndex + 1);
            } else {
                // Manual run outside the configured window: use remaining count based on previous runs this cycle
                $installmentIndex = 1;
                $remainingInstallments = $totalInstallments;
            }

            if ($remainingInstallments <= 1) {
                $amount = $availableBalance;
            } else {
                $amount = round($availableBalance / $remainingInstallments, 4);
            }
        }

        $existingRun = DeferredRevenueRun::where('rule_id', $rule->id)
            ->where('period_key', $periodKey)
            ->whereIn('status', ['draft', 'posted'])
            ->first();

        $canExecute = $availableBalance > 0 && $amount > 0 && !$existingRun;
        $reason = null;

        if ($existingRun) {
            $reason = __('This period (:period) has already been recognized.', ['period' => $periodKey]);
        } elseif ($availableBalance <= 0) {
            $reason = __('No available credit balance in the deferred revenue account as of :date.', ['date' => $date->toDateString()]);
        }

        $locale = app()->getLocale();
        $deferredName = $rule->deferredAccount?->translate($locale)?->name
            ?? $rule->deferredAccount?->translate('ar')?->name
            ?? $rule->deferredAccount?->code;
        $revenueName = $rule->revenueAccount?->translate($locale)?->name
            ?? $rule->revenueAccount?->translate('ar')?->name
            ?? $rule->revenueAccount?->code;

        return [
            'rule_id' => $rule->id,
            'rule_name' => $rule->name,
            'recognition_date' => $date->toDateString(),
            'period_key' => $periodKey,
            'method' => $rule->recognition_method->value,
            'method_label' => $rule->recognition_method->label(),
            'execution_mode' => $rule->execution_mode->value,
            'execution_mode_label' => $rule->execution_mode->label(),
            'installment_index' => $installmentIndex,
            'total_installments' => $totalInstallments,
            'deferred_account_code' => $rule->deferredAccount?->code,
            'deferred_account_name' => $deferredName,
            'revenue_account_code' => $rule->revenueAccount?->code,
            'revenue_account_name' => $revenueName,
            'available_balance' => round($availableBalance, 4),
            'recognized_amount' => round($amount, 4),
            'remaining_after' => round(max(0, $availableBalance - $amount), 4),
            'already_run' => (bool) $existingRun,
            'existing_entry_id' => $existingRun?->journal_entry_id,
            'can_execute' => $canExecute,
            'reason' => $reason,
        ];
    }

    /**
     * Execute deferred revenue recognition for a single rule and generate its Journal Entry.
     */
    public function executeRule(
        DeferredRevenueRule $rule,
        ?Carbon $asOfDate = null,
        string $triggerSource = 'manual',
        ?int $userId = null,
        bool $force = false
    ): DeferredRevenueRun {
        $rule->loadMissing(['deferredAccount.translations', 'revenueAccount.translations', 'journal', 'entity']);
        $date = ($asOfDate ?? now())->copy()->startOfDay();
        $preview = $this->previewRule($rule, $date);

        if ($preview['already_run'] && !$force) {
            throw ValidationException::withMessages([
                'period' => [$preview['reason']],
            ]);
        }

        if ($preview['available_balance'] <= 0 || $preview['recognized_amount'] <= 0) {
            if ($triggerSource === 'scheduled') {
                return DeferredRevenueRun::updateOrCreate(
                    ['rule_id' => $rule->id, 'period_key' => $preview['period_key']],
                    [
                        'entity_id' => $rule->entity_id,
                        'recognition_date' => $date->toDateString(),
                        'installment_index' => $preview['installment_index'],
                        'total_installments' => $preview['total_installments'],
                        'deferred_balance_before' => 0,
                        'recognized_amount' => 0,
                        'status' => 'skipped',
                        'trigger_source' => $triggerSource,
                        'notes' => __('No available deferred balance to recognize.'),
                        'executed_by' => $userId ?? auth()->id(),
                    ]
                );
            }

            throw ValidationException::withMessages([
                'balance' => [$preview['reason'] ?? __('No available deferred balance to recognize.')],
            ]);
        }

        $journal = $this->resolveJournalForRule($rule);
        if (!$journal) {
            throw ValidationException::withMessages([
                'journal_id' => [__('No active journal found for this entity. Please assign a journal to the rule.')],
            ]);
        }

        $periodKey = $preview['period_key'];
        if ($force && $preview['already_run']) {
            $periodKey = $preview['period_key'] . '-' . now()->format('His');
        }

        $amount = (float) $preview['recognized_amount'];
        $narration = $rule->recognition_method === RecognitionMethod::MONTHLY
            ? __('Deferred revenue recognition (:rule) — Installment :index/:total (:period)', [
                'rule' => $rule->name,
                'index' => $preview['installment_index'],
                'total' => $preview['total_installments'],
                'period' => $preview['period_key'],
            ])
            : __('Deferred revenue recognition (:rule) — :date', [
                'rule' => $rule->name,
                'date' => $date->toDateString(),
            ]);

        $entryData = [
            'entity_id' => $rule->entity_id,
            'journal_id' => $journal->id,
            'entry_date' => $date->toDateString(),
            'accounting_date' => $date->toDateString(),
            'reference' => 'DEF-REV-' . $rule->id . '-' . $preview['period_key'],
            'entry_type' => JournalEntryType::MANUAL->value,
            'narration' => $narration,
            'post_immediately' => $rule->execution_mode === RecognitionExecutionMode::AUTO_POST,
        ];

        $lines = [
            [
                'account_id' => $rule->deferred_account_id,
                'cost_center_id' => $rule->cost_center_id,
                'description' => $narration,
                'debit' => $amount,
                'credit' => 0,
                'line_order' => 1,
            ],
            [
                'account_id' => $rule->revenue_account_id,
                'cost_center_id' => $rule->cost_center_id,
                'description' => $narration,
                'debit' => 0,
                'credit' => $amount,
                'line_order' => 2,
            ],
        ];

        try {
            $entry = $this->journalEntryService->create($entryData, $lines, $userId);

            $runStatus = $entry->isPosted() ? 'posted' : 'draft';

            $run = DeferredRevenueRun::updateOrCreate(
                ['rule_id' => $rule->id, 'period_key' => $periodKey],
                [
                    'entity_id' => $rule->entity_id,
                    'journal_entry_id' => $entry->id,
                    'recognition_date' => $date->toDateString(),
                    'installment_index' => $preview['installment_index'],
                    'total_installments' => $preview['total_installments'],
                    'deferred_balance_before' => $preview['available_balance'],
                    'recognized_amount' => $amount,
                    'status' => $runStatus,
                    'trigger_source' => $triggerSource,
                    'notes' => $narration,
                    'executed_by' => $userId ?? auth()->id(),
                ]
            );

            $rule->update(['last_recognized_at' => now()]);

            return $run;
        } catch (Throwable $e) {
            Log::error('Deferred revenue recognition failed', [
                'rule_id' => $rule->id,
                'date' => $date->toDateString(),
                'error' => $e->getMessage(),
            ]);

            if ($triggerSource === 'scheduled') {
                return DeferredRevenueRun::updateOrCreate(
                    ['rule_id' => $rule->id, 'period_key' => $periodKey],
                    [
                        'entity_id' => $rule->entity_id,
                        'recognition_date' => $date->toDateString(),
                        'installment_index' => $preview['installment_index'],
                        'total_installments' => $preview['total_installments'],
                        'deferred_balance_before' => $preview['available_balance'],
                        'recognized_amount' => 0,
                        'status' => 'failed',
                        'trigger_source' => $triggerSource,
                        'notes' => $e->getMessage(),
                        'executed_by' => $userId ?? auth()->id(),
                    ]
                );
            }

            throw $e;
        }
    }

    /**
     * Run all active rules that are due on $asOfDate (or all active rules if $ignoreSchedule is true).
     */
    public function runDueRules(
        ?Carbon $asOfDate = null,
        ?int $entityId = null,
        string $triggerSource = 'scheduled',
        ?int $userId = null,
        bool $ignoreSchedule = false
    ): array {
        $date = ($asOfDate ?? now())->copy()->startOfDay();

        $query = DeferredRevenueRule::with(['deferredAccount', 'revenueAccount', 'journal'])
            ->active()
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId));

        $rules = $query->get();

        $summary = [
            'date' => $date->toDateString(),
            'processed' => 0,
            'skipped' => 0,
            'failed' => 0,
            'runs' => [],
        ];

        foreach ($rules as $rule) {
            if (!$ignoreSchedule && !$this->isRuleDueOnDate($rule, $date)) {
                continue;
            }

            $preview = $this->previewRule($rule, $date);
            if ($preview['already_run']) {
                $summary['skipped']++;
                continue;
            }

            try {
                $run = $this->executeRule($rule, $date, $triggerSource, $userId);
                $summary['runs'][] = $run;

                if (in_array($run->status, ['draft', 'posted'], true)) {
                    $summary['processed']++;
                } elseif ($run->status === 'skipped') {
                    $summary['skipped']++;
                } else {
                    $summary['failed']++;
                }
            } catch (Throwable $e) {
                $summary['failed']++;
            }
        }

        return $summary;
    }

    /**
     * Seed default Astro deferred revenue rules (2105 -> 4101) for an entity if accounts exist.
     */
    public function seedDefaultRulesForEntity(int $entityId, ?int $userId = null): int
    {
        $defaults = [
            [
                'name' => 'تحويل رسوم التسجيل المقدمة إلى إيراد فعلي',
                'deferred_code' => '21050101',
                'revenue_code' => '41010201',
                'method' => RecognitionMethod::LUMP_SUM->value,
                'installment_months' => 1,
            ],
            [
                'name' => 'تحويل الرسوم الدراسية المقدمة إلى إيراد فعلي',
                'deferred_code' => '21050201',
                'revenue_code' => '41010101',
                'method' => RecognitionMethod::LUMP_SUM->value,
                'installment_months' => 1,
            ],
            [
                'name' => 'تحويل رسوم التقييم المقدمة إلى إيراد فعلي',
                'deferred_code' => '21050301',
                'revenue_code' => '41010301',
                'method' => RecognitionMethod::LUMP_SUM->value,
                'installment_months' => 1,
            ],
        ];

        $defaultJournal = Journal::where('entity_id', $entityId)
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN type = 'general' THEN 0 ELSE 1 END")
            ->first();

        $created = 0;

        foreach ($defaults as $item) {
            $deferredAccount = Account::where('entity_id', $entityId)
                ->where('code', $item['deferred_code'])
                ->first();
            $revenueAccount = Account::where('entity_id', $entityId)
                ->where('code', $item['revenue_code'])
                ->first();

            if (!$deferredAccount || !$revenueAccount) {
                continue;
            }

            $exists = DeferredRevenueRule::where('entity_id', $entityId)
                ->where('deferred_account_id', $deferredAccount->id)
                ->where('revenue_account_id', $revenueAccount->id)
                ->exists();

            if ($exists) {
                continue;
            }

            DeferredRevenueRule::create([
                'entity_id' => $entityId,
                'name' => $item['name'],
                'deferred_account_id' => $deferredAccount->id,
                'revenue_account_id' => $revenueAccount->id,
                'journal_id' => $defaultJournal?->id,
                'recognition_month' => 9,
                'recognition_day' => 1,
                'recognition_method' => $item['method'],
                'installment_months' => $item['installment_months'],
                'execution_mode' => RecognitionExecutionMode::DRAFT->value,
                'is_active' => true,
                'created_by' => $userId ?? auth()->id(),
                'updated_by' => $userId ?? auth()->id(),
            ]);

            $created++;
        }

        return $created;
    }

    /**
     * Resolve which journal to use for a rule's recognition entry.
     */
    protected function resolveJournalForRule(DeferredRevenueRule $rule): ?Journal
    {
        if ($rule->journal && $rule->journal->is_active) {
            return $rule->journal;
        }

        return Journal::where('entity_id', $rule->entity_id)
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN type = ? THEN 0 ELSE 1 END", [JournalType::GENERAL->value])
            ->first();
    }
}
