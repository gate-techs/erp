<?php

namespace Modules\Accounting\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Repositories\Concerns\ReadsReceipts;
use Modules\Accounting\Repositories\Contracts\RegistrationFormRepositoryInterface;

class RegistrationFormRepository implements RegistrationFormRepositoryInterface
{
    use ReadsReceipts;

    private const DETAILS = 'accounting_registration_form_details';

    //--------------------------------------------------
    public function version(): string
    {
        $entries = DB::table('journal_entries')->selectRaw('COUNT(*) as entries, MAX(id) as last_id, MAX(updated_at) as changed_at')->first();

        $details = DB::table(self::DETAILS)->selectRaw('COUNT(*) as forms, MAX(updated_at) as changed_at')->first();

        return md5(implode('|', [$details->forms, $details->changed_at, $entries->entries, $entries->last_id, $entries->changed_at, $this->accounts()->pluck('id')->sort()->implode(',')]));
    }

    //--------------------------------------------------
    public function years(): array
    {
        return DB::table('journal_entries as je')
            ->whereNull('je.deleted_at')
            ->where('je.status', JournalEntryStatus::POSTED->value)
            ->whereIn('je.entity_id', $this->accounts()->pluck('entity_id')->unique())
            ->where('je.reference', 'like', $this->formPattern('20__-20__'))
            ->distinct()
            ->selectRaw("REGEXP_SUBSTR(je.reference, '20[0-9]{2}-20[0-9]{2}') as year")
            ->orderByDesc('year')
            ->pluck('year')
            ->all();
    }

    //--------------------------------------------------
    public function formsOfYear(string $year): Collection
    {
        $query = $this->lines(['receivable', 'registration', 'tuition', 'registration_discount', 'tuition_discount', 'registration_advance', 'tuition_advance', 'refunds', 'settlement'])
            ->leftJoin(self::DETAILS . ' as detail', 'detail.form_code', '=', 'je.reference')
            ->where('je.reference', 'like', $this->formPattern($year))
            // A receipt has the form it paid as its reference
            ->whereRaw("NOT ({$this->isReceipt()})")
            ->groupBy('je.reference')
            ->selectRaw("je.reference as code, SUBSTRING_INDEX(je.reference, '-', 1) as student_code")
            ->selectRaw('MAX(detail.student_name) as student_name, MAX(detail.student_name_en) as student_name_en, MAX(detail.guardian_name) as guardian_name')
            ->selectRaw('MAX(detail.stage) as stage, MAX(detail.is_withdrawal) as is_withdrawal')
            ->selectRaw('COALESCE(MAX(detail.cost_center_id), MAX(jel.cost_center_id)) as cost_center_id')
            ->selectRaw('COALESCE(MAX(detail.form_date), MIN(je.entry_date)) as form_date');

        $sum = fn (string $kinds, string $amount, string $as) => $query->selectRaw(
            "SUM(CASE WHEN jel.account_id IN ({$this->idList(explode(',', $kinds))}) THEN {$amount} ELSE 0 END) as {$as}"
        );

        $sum('registration', 'jel.credit - jel.debit', 'registration_gross');
        $sum('tuition', 'jel.credit - jel.debit', 'tuition_gross');
        $sum('registration_discount', 'jel.debit - jel.credit', 'registration_discount');
        $sum('tuition_discount', 'jel.debit - jel.credit', 'tuition_discount');
        $sum('registration_advance', 'jel.credit', 'registration_advance');
        $sum('tuition_advance', 'jel.credit', 'tuition_advance');
        // What was paid for an earlier form of the student is moved to this one through the income accounts
        $moved = "je.narration REGEXP '(against|مقابل) Fees'";
        $sum('registration', "CASE WHEN {$moved} THEN jel.debit ELSE 0 END", 'registration_moved');
        $sum('tuition', "CASE WHEN {$moved} THEN jel.debit ELSE 0 END", 'tuition_moved');
        $sum('settlement', 'jel.debit - jel.credit', 'settled');
        $sum('registration,tuition', 'jel.credit', 'has_fees');
        $sum('registration,tuition,refunds', "CASE WHEN {$moved} THEN 0 ELSE jel.debit END", 'reversed');

        return $query
            ->selectRaw("MIN(CASE WHEN jel.account_id IN ({$this->idList(['registration', 'tuition'])}) THEN je.entry_date END) as start_date")
            ->get();
    }

    //--------------------------------------------------
    public function receiptsOfYear(string $year): Collection
    {
        $names = "%School%Expenses-{$year}-%";

        // The narration of nearly every receipt names its form; the few others only name it on their line
        return $this->receipts($this->lines(['receivable'])->where('je.narration', 'like', $names))
            ->concat($this->receipts(
                $this->posted(DB::table('journal_entry_lines as jel')->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id'), ['receivable'])
                    ->where('jel.description', 'like', $names)
                    ->whereRaw("COALESCE(je.narration, '') NOT LIKE ?", [$names])
            ));
    }

    //--------------------------------------------------
    private function receipts(Builder $lines): Collection
    {
        return $lines
            ->where('jel.credit', '>', 0)
            // A reversed receipt paid nothing
            ->whereNotExists(fn ($reversal) => $reversal->from('journal_entries as reversal')
                ->whereColumn('reversal.reversed_entry_id', 'je.id')
                ->whereNull('reversal.deleted_at'))
            ->whereRaw("({$this->isReceipt()})")
            ->groupBy('je.id', 'jel.description')
            ->selectRaw('MAX(je.narration) as narration, jel.description, SUM(jel.credit) as credit, MIN(je.entry_date) as entry_date, MAX(je.reference) as reference')
            ->get();
    }

    //--------------------------------------------------
    public function students(array $studentIds): Collection
    {
        $locale = app()->getLocale();

        $query = DB::table('students as student')
            ->leftJoin('classroom_translations as class', fn ($join) => $join
                ->on('class.classroom_id', '=', 'student.classroom_id')->where('class.locale', $locale))
            ->leftJoin('users as parent', 'parent.id', '=', 'student.parent_id')
            ->select('student.id', 'student.civil_id', 'student.birth_date', 'class.title as class', 'parent.name as guardian')
            ->addSelect('student.father_civil_id', 'student.father_mobile', 'student.mother_civil_id', 'student.mother_mobile');

        foreach (['ar', 'en'] as $language) {
            $query->leftJoin("student_translations as name_{$language}", fn ($join) => $join
                ->on("name_{$language}.student_id", '=', 'student.id')->where("name_{$language}.locale", $language))
                ->addSelect("name_{$language}.student_name as name_{$language}");
        }

        return $query->whereIn('student.id', $studentIds)->get()->keyBy('id');
    }

    //--------------------------------------------------
    public function stages(): Collection
    {
        return DB::table(self::DETAILS)
            ->whereNotNull('stage')
            ->distinct()
            ->orderByRaw("FIELD(stage, 'Toddlers', 'Pre-KG', 'KG1', 'KG2')")
            ->pluck('stage', 'stage');
    }

    //--------------------------------------------------
    /**
     * Posted lines on these kinds of account (see accounting.registration_forms.accounts).
     * The entries are read first: few of them belong to a year, while the receivable account has most of the lines.
     */
    private function lines(array $kinds): Builder
    {
        return $this->posted(DB::table('journal_entries as je')
            ->join(DB::raw('journal_entry_lines as jel force index (journal_entry_lines_journal_entry_id_index)'), 'jel.journal_entry_id', '=', 'je.id'), $kinds);
    }

    //--------------------------------------------------
    private function posted(Builder $lines, array $kinds): Builder
    {
        return $lines
            ->whereNull('je.deleted_at')
            ->where('je.status', JournalEntryStatus::POSTED->value)
            ->whereRaw("jel.account_id IN ({$this->idList($kinds)})");
    }

    //--------------------------------------------------
    /**
     * Account ids for an SQL list.
     */
    private function idList(array $kinds): string
    {
        $codes = config('accounting.registration_forms.accounts');
        $ids = $this->accounts()->whereIn('code', array_merge(...array_map(fn (string $kind) => $codes[$kind], $kinds)))->pluck('id');

        return $ids->map(fn ($id) => (int) $id)->implode(',') ?: '0';
    }

    //--------------------------------------------------
    /** Read through the model, so an entity the user has no access to stays out. */
    private function accounts(): Collection
    {
        return once(fn () => Account::query()
            ->whereIn('code', array_merge(...array_values(config('accounting.registration_forms.accounts'))))
            ->get(['id', 'code', 'entity_id']));
    }

    //--------------------------------------------------
    private function formPattern(string $year): string
    {
        return "S%-School%Expenses-{$year}-%";
    }
}
