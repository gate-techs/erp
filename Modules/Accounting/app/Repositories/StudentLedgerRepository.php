<?php

namespace Modules\Accounting\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\CostCenter;
use Modules\Accounting\Models\PostingRule;
use Modules\Accounting\Repositories\Concerns\ReadsStudentCodes;
use Modules\Accounting\Repositories\Contracts\StudentLedgerRepositoryInterface;
use Modules\Accounting\Services\PostingRuleService;

class StudentLedgerRepository implements StudentLedgerRepositoryInterface
{
    use ReadsStudentCodes;

    /** These rules debit the students' receivable. */
    private const FEE_RULES = [
        PostingRuleService::RULE_STUDENT_FEE_FULL,
        PostingRuleService::RULE_STUDENT_REGISTRATION_FEE,
        PostingRuleService::RULE_STUDENT_TRIPS_FEE,
        PostingRuleService::RULE_STUDENT_WINTER_CLUB_FEE,
        PostingRuleService::RULE_STUDENT_SUMMER_CLUB_FEE,
        PostingRuleService::RULE_STUDENT_RAMADAN_CLUB_FEE,
    ];

    /** The receivable of an entity that has no such rule yet. */
    private const DEFAULT_ACCOUNT_CODE = '1113111001';

    //--------------------------------------------------
    public function accountCodes(array $filters): array
    {
        return $this->accounts($filters)->pluck('code')->unique()->values()->all();
    }

    //--------------------------------------------------
    public function totalsByStudent(array $filters): Collection
    {
        $from = $filters['from_date'];

        $totals = $this->lines($filters)
            ->groupBy('jel.partner_name')
            ->select('jel.partner_name')
            ->selectRaw('MAX(CASE WHEN jel.cost_center_id IS NOT NULL THEN jel.id END) as center_line_id')
            ->selectRaw('SUM(CASE WHEN je.entry_date < ? THEN jel.debit ELSE 0 END) as opening_debit', [$from])
            ->selectRaw('SUM(CASE WHEN je.entry_date < ? THEN jel.credit ELSE 0 END) as opening_credit', [$from])
            ->selectRaw('SUM(CASE WHEN je.entry_date >= ? THEN jel.debit ELSE 0 END) as period_debit', [$from])
            ->selectRaw('SUM(CASE WHEN je.entry_date >= ? THEN jel.credit ELSE 0 END) as period_credit', [$from])
            ->selectRaw('SUM(CASE WHEN je.entry_date >= ? THEN 1 ELSE 0 END) as period_lines', [$from]);

        return DB::query()
            ->fromSub($totals, 'totals')
            ->leftJoin('journal_entry_lines as center_line', 'center_line.id', '=', 'totals.center_line_id')
            ->select('totals.*', 'center_line.cost_center_id')
            ->get();
    }

    //--------------------------------------------------
    public function netBalance(array $filters): float
    {
        return round((float) $this->lines($filters)->sum(DB::raw('jel.debit - jel.credit')), 3);
    }

    //--------------------------------------------------
    public function movementsOf(array $partnerNames, array $filters): Collection
    {
        return $this->lines($filters)
            ->whereIn('jel.partner_name', $partnerNames)
            ->orderBy('je.entry_date')
            ->orderBy('jel.id')
            ->get(['jel.partner_name', 'jel.debit', 'jel.credit', 'jel.description', 'je.narration', 'je.reference', 'je.entry_number', 'je.entry_date']);
    }

    //--------------------------------------------------
    public function creditsWithCounterAccount(array $filters): Collection
    {
        $counterAccount = DB::table('journal_entry_lines as other')
            ->whereColumn('other.journal_entry_id', 'jel.journal_entry_id')
            ->where('other.debit', '>', 0)
            ->orderByDesc('other.debit')
            ->orderBy('other.id')
            ->limit(1)
            ->select('other.account_id');

        $credits = $this->lines($filters)
            ->where('je.entry_date', '>=', $filters['from_date'])
            ->where('jel.credit', '>', 0)
            ->select('jel.id', 'jel.journal_entry_id', 'jel.credit', 'jel.description', 'je.narration', 'je.entry_date')
            ->selectSub($counterAccount, 'counter_account_id');

        return DB::query()
            ->fromSub($credits, 'credits')
            ->leftJoin('accounts', 'accounts.id', '=', 'credits.counter_account_id')
            ->orderBy('credits.entry_date')
            ->orderBy('credits.id')
            ->get(['credits.*', 'accounts.code as counter_code']);
    }

    //--------------------------------------------------
    public function accountNames(array $accountIds): Collection
    {
        return Account::query()->with('translations')->findMany($accountIds)->pluck('name', 'id');
    }

    //--------------------------------------------------
    public function costCenterNames(array $ids): Collection
    {
        return CostCenter::query()->with('translations')->findMany($ids)->pluck('name', 'id');
    }

    //--------------------------------------------------
    public function students(array $codes): Collection
    {
        $names = $this->studentNames($codes);
        $ids = $this->studentIds(array_keys($names));
        $parents = DB::table('students')
            ->join('users', 'users.id', '=', 'students.parent_id')
            ->whereIn('students.id', array_unique($ids))
            ->get(['students.id', 'users.id as parent_id', 'users.name as parent'])
            ->keyBy('id');

        return collect($names)->map(fn (string $name, string $code) => (object) [
            'name' => $name,
            'parent_id' => $parents->get($ids[$code])?->parent_id,
            'parent' => $parents->get($ids[$code])?->parent,
        ]);
    }

    //--------------------------------------------------
    /** Receivable accounts of the students, as the posting rules of each entity have them. */
    private function accounts(array $filters): Collection
    {
        $ofRules = PostingRule::query()
            ->when($filters['entity_id'], fn ($q, $id) => $q->where('entity_id', $id))
            ->whereIn('rule_key', self::FEE_RULES)
            ->whereNotNull('debit_account_id')
            ->get(['entity_id', 'debit_account_id']);

        return Account::query()
            ->whereIn('id', $ofRules->pluck('debit_account_id'))
            ->orWhere(fn ($query) => $query
                ->where('code', self::DEFAULT_ACCOUNT_CODE)
                ->when($filters['entity_id'], fn ($q, $id) => $q->where('entity_id', $id))
                ->whereNotIn('entity_id', $ofRules->pluck('entity_id')))
            ->get(['id', 'code']);
    }

    //--------------------------------------------------
    private function lines(array $filters): Builder
    {
        return DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->whereNull('je.deleted_at')
            ->where('je.status', JournalEntryStatus::POSTED->value)
            ->where('je.entry_date', '<=', $filters['to_date'])
            ->whereIn('jel.account_id', once(fn () => $this->accounts($filters)->pluck('id')))
            ->when($filters['cost_center_id'], fn ($query, $id) => $query->where('jel.cost_center_id', $id))
            ->when($filters['student'], fn ($query, $student) => $query->whereIn('jel.partner_name', $this->namesOf($student)));
    }

    //--------------------------------------------------
    /** @return string[] what the books call the students with this code or name */
    private function namesOf(string $student): array
    {
        return once(fn () => preg_match('/^S\d+$/i', $student)
            ? [$student]
            : [$student, ...$this->codesOfNames('%' . addcslashes($student, '\\%_') . '%')]);
    }
}
