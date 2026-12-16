<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\AccountType;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Exceptions\PostingRuleException;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\FiscalYear;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\LockDate;
use Modules\Accounting\Models\PostingRule;

/**
 * Year-end closing.
 *
 * Produces one closing entry that zeroes every income and expense account with
 * a balance inside the fiscal year and moves the net result to the retained
 * earnings account chosen on the routing screen.
 *
 * Nothing here decides an account by code: the retained earnings account comes
 * from the «إقفال السنة المالية» routing rule, and the entry is refused with a
 * clear message while that rule is missing, stopped, or incomplete.
 *
 * Idempotency: the entry carries source_reference = CLOSE-FY-<id>, which has a
 * unique index, so a fiscal year can never be closed twice.
 */
class FiscalYearClosingService
{
    public function __construct(
        protected PostingRuleService $postingRules,
        protected JournalEntryService $journalEntries
    ) {}

    public function sourceReference(FiscalYear $fiscalYear): string
    {
        return 'CLOSE-FY-' . $fiscalYear->id;
    }

    /**
     * Balances of every income and expense account inside the fiscal year.
     *
     * @return array{lines: array<int, array<string, mixed>>, revenue: float, expense: float, net: float, balanced: bool}
     */
    public function balances(FiscalYear $fiscalYear): array
    {
        $rows = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'jel.account_id')
            ->where('je.entity_id', $fiscalYear->entity_id)
            ->whereNull('je.deleted_at')
            ->where('je.status', JournalEntryStatus::POSTED->value)
            ->whereIn('a.account_type', [AccountType::INCOME->value, AccountType::EXPENSE->value])
            ->whereDate('je.accounting_date', '>=', $fiscalYear->start_date->toDateString())
            ->whereDate('je.accounting_date', '<=', $fiscalYear->end_date->toDateString())
            ->groupBy('a.id', 'a.code', 'a.account_type')
            ->selectRaw('a.id as account_id, a.code as code, a.account_type as account_type, COALESCE(SUM(jel.debit),0) as total_debit, COALESCE(SUM(jel.credit),0) as total_credit')
            ->get();

        $lines = [];
        $revenue = 0.0;
        $expense = 0.0;

        foreach ($rows as $row) {
            $debit = (float) $row->total_debit;
            $credit = (float) $row->total_credit;
            $isIncome = $row->account_type === AccountType::INCOME->value;

            // The balance we must clear: credit balance for income, debit for expense.
            $balance = $isIncome ? round($credit - $debit, 4) : round($debit - $credit, 4);

            if (abs($balance) < 0.0001) {
                continue;
            }

            if ($isIncome) {
                $revenue += $balance;
            } else {
                $expense += $balance;
            }

            $lines[] = [
                'account_id' => (int) $row->account_id,
                'code' => (string) $row->code,
                'account_type' => (string) $row->account_type,
                'balance' => $balance,
                // Income with a credit balance is debited to clear it, and the
                // other way round; a negative balance reverses the direction.
                'debit' => $isIncome ? $balance : 0.0,
                'credit' => $isIncome ? 0.0 : $balance,
            ];
        }

        $revenue = round($revenue, 4);
        $expense = round($expense, 4);
        $net = round($revenue - $expense, 4);

        $debitTotal = round(array_sum(array_map(fn ($line) => max(0, $line['debit']), $lines)), 4);
        $creditTotal = round(array_sum(array_map(fn ($line) => max(0, $line['credit']), $lines)), 4);

        return [
            'lines' => $lines,
            'revenue' => $revenue,
            'expense' => $expense,
            'net' => $net,
            'debit_total' => $debitTotal,
            'credit_total' => $creditTotal,
        ];
    }

    /**
     * Everything the accountant needs to see before pressing close.
     *
     * @return array<string, mixed>
     */
    public function preview(FiscalYear $fiscalYear): array
    {
        $balances = $this->balances($fiscalYear);
        $rule = $this->postingRules->getRule($fiscalYear->entity_id, PostingRuleService::RULE_FISCAL_YEAR_CLOSING);
        $blockers = $this->blockers($fiscalYear, $balances, $rule);

        $net = $balances['net'];
        $retainedName = $this->accountLabel($this->retainedEarningsAccount($rule));

        $lines = [];
        foreach ($balances['lines'] as $line) {
            $lines[] = [
                'account_id' => $line['account_id'],
                'code' => $line['code'],
                'name' => $this->accountLabel(Account::find($line['account_id'])),
                'type' => $line['account_type'] === AccountType::INCOME->value ? 'income' : 'expense',
                'debit' => round($line['debit'], 3),
                'credit' => round($line['credit'], 3),
                'balance' => round($line['balance'], 3),
            ];
        }

        return [
            'fiscal_year' => $fiscalYear,
            'entry_date' => $fiscalYear->end_date?->toDateString(),
            'reference' => $this->sourceReference($fiscalYear),
            'lines' => $lines,
            'revenue' => round($balances['revenue'], 3),
            'expense' => round($balances['expense'], 3),
            'net' => round($net, 3),
            'result' => $net > 0 ? 'profit' : ($net < 0 ? 'loss' : 'zero'),
            'retained_account_id' => $this->retainedEarningsAccount($rule)?->id,
            'retained_account_name' => $retainedName,
            'rule_key' => PostingRuleService::RULE_FISCAL_YEAR_CLOSING,
            'existing_entry' => $this->existingEntry($fiscalYear),
            'allowed' => empty($blockers),
            'blockers' => $blockers,
        ];
    }

    /**
     * @param array<string, mixed> $balances
     * @return string[]
     */
    public function blockers(FiscalYear $fiscalYear, ?array $balances = null, ?PostingRule $rule = null): array
    {
        $balances = $balances ?? $this->balances($fiscalYear);
        $rule = $rule ?? $this->postingRules->getRule($fiscalYear->entity_id, PostingRuleService::RULE_FISCAL_YEAR_CLOSING);
        $blockers = [];

        if ($fiscalYear->status !== 'open') {
            $blockers[] = __('السنة المالية مقفولة بالفعل.');
        }

        if ($existing = $this->existingEntry($fiscalYear)) {
            $blockers[] = __('يوجد قيد إقفال لهذه السنة بالفعل: :number.', ['number' => $existing->entry_number]);
        }

        $lockDate = LockDate::where('entity_id', $fiscalYear->entity_id)->first();
        $entryDate = $fiscalYear->end_date;

        if ($lockDate && $entryDate) {
            foreach ([
                'lock_all_date' => __('قفل كل التواريخ'),
                'fiscal_year_lock_date' => __('قفل السنة المالية'),
                'hard_lock_date' => __('القفل الصلب'),
            ] as $field => $label) {
                $lockedUntil = $lockDate->{$field};

                if ($lockedUntil && Carbon::parse($lockedUntil)->gte($entryDate)) {
                    $blockers[] = __('تاريخ الإقفال :date يقع داخل فترة مقفولة (:label حتى :until).', [
                        'date' => $entryDate->toDateString(),
                        'label' => $label,
                        'until' => Carbon::parse($lockedUntil)->toDateString(),
                    ]);
                }
            }
        }

        $draftCount = JournalEntry::where('entity_id', $fiscalYear->entity_id)
            ->whereNull('deleted_at')
            ->where('status', JournalEntryStatus::DRAFT->value)
            ->whereDate('accounting_date', '>=', $fiscalYear->start_date->toDateString())
            ->whereDate('accounting_date', '<=', $fiscalYear->end_date->toDateString())
            ->count();

        if ($draftCount > 0) {
            $blockers[] = __('يوجد :count قيد مسودة داخل السنة المالية. رحّلها أو ألغها قبل الإقفال.', ['count' => $draftCount]);
        }

        if (empty($balances['lines'])) {
            $blockers[] = __('لا توجد أرصدة إيرادات أو مصروفات مرحّلة داخل هذه السنة المالية.');
        }

        if (!$rule) {
            $blockers[] = __('لا توجد قاعدة توجيه محاسبية للإقفال: أضف قاعدة «إقفال السنة المالية» من إعدادات التوجيه المحاسبية.');
        } elseif (!$rule->is_active) {
            $blockers[] = __('قاعدة التوجيه «إقفال السنة المالية» موقوفة، فلا يمكن الإقفال.');
        } else {
            if (!$rule->credit_account_id) {
                $blockers[] = __('قاعدة التوجيه «إقفال السنة المالية» غير مكتملة: لم يُحدد حساب الأرباح المحتجزة (الطرف الدائن).');
            }
            if (!$rule->journal_id) {
                $blockers[] = __('قاعدة التوجيه «إقفال السنة المالية» غير مكتملة: لم يُحدد دفتر اليومية.');
            }
        }

        return $blockers;
    }

    /**
     * Post the closing entry and close the fiscal year.
     *
     * @throws PostingRuleException when the closing rule cannot drive the entry
     */
    public function close(FiscalYear $fiscalYear, ?int $userId = null): JournalEntry
    {
        $preview = $this->preview($fiscalYear);

        if (!empty($preview['blockers'])) {
            throw new \RuntimeException(implode(' ', $preview['blockers']));
        }

        $rule = $this->postingRules->requireClosingRule($fiscalYear->entity_id);
        $balances = $this->balances($fiscalYear);
        $net = $balances['net'];
        $retainedId = (int) $rule->credit_account_id;

        $lines = [];

        foreach ($balances['lines'] as $line) {
            $debit = (float) $line['debit'];
            $credit = (float) $line['credit'];

            // A negative side means the account sits on the opposite side of
            // its natural balance, so the clearing line swaps over.
            if ($debit < 0) {
                $credit = abs($debit);
                $debit = 0.0;
            }

            if ($credit < 0) {
                $debit = abs($credit);
                $credit = 0.0;
            }

            if (abs($debit) < 0.0001 && abs($credit) < 0.0001) {
                continue;
            }

            $lines[] = [
                'account_id' => $line['account_id'],
                'description' => __('إقفال حساب :code', ['code' => $line['code']]),
                'debit' => round($debit, 4),
                'credit' => round($credit, 4),
                'line_order' => count($lines) + 1,
            ];
        }

        if (abs($net) > 0.0001) {
            $lines[] = [
                'account_id' => $retainedId,
                'description' => $net > 0 ? __('صافي ربح السنة المالية') : __('صافي خسارة السنة المالية'),
                'debit' => $net < 0 ? abs($net) : 0,
                'credit' => $net > 0 ? $net : 0,
                'line_order' => count($lines) + 1,
            ];
        }

        if (count($lines) < 2) {
            throw new \RuntimeException(__('قيد الإقفال يحتاج سطرين على الأقل.'));
        }

        $entry = $this->journalEntries->create([
            'entity_id' => (int) $fiscalYear->entity_id,
            'journal_id' => (int) $rule->journal_id,
            'fiscal_year_id' => (int) $fiscalYear->id,
            'entry_date' => $fiscalYear->end_date->toDateString(),
            'accounting_date' => $fiscalYear->end_date->toDateString(),
            'reference' => $this->sourceReference($fiscalYear),
            'source_reference' => $this->sourceReference($fiscalYear),
            'entry_type' => JournalEntryType::CLOSING->value,
            'narration' => __('إقفال السنة المالية :from — :to', [
                'from' => $fiscalYear->start_date->toDateString(),
                'to' => $fiscalYear->end_date->toDateString(),
            ]),
            'post_immediately' => (bool) $rule->auto_post,
        ], $lines, $userId);

        $fiscalYear->update([
            'status' => 'closed',
            'closed_by' => $userId,
            'closed_at' => now(),
        ]);

        return $entry;
    }

    protected function existingEntry(FiscalYear $fiscalYear): ?JournalEntry
    {
        return JournalEntry::where('entity_id', $fiscalYear->entity_id)
            ->where('source_reference', $this->sourceReference($fiscalYear))
            ->first();
    }

    protected function retainedEarningsAccount(?PostingRule $rule): ?Account
    {
        if (!$rule) {
            return null;
        }

        $id = $rule->debit_account_id ?: $rule->credit_account_id;

        return $id ? Account::with('translations')->find($id) : null;
    }

    protected function accountLabel(?Account $account): ?string
    {
        if (!$account) {
            return null;
        }

        $name = $account->translate(app()->getLocale())?->name
            ?? $account->translate('ar')?->name
            ?? $account->code;

        return '[' . $account->code . '] ' . $name;
    }
}
