<?php

namespace Modules\Accounting\Repositories\Concerns;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Support\LedgerParty;

/** The books know the students by their codes only: finds the student of a code, and the codes of a student. */
trait ReadsStudentCodes
{
    //--------------------------------------------------
    /**
     * Codes of the old system. They are in the number of the fee document, and for some students in the civil ID.
     */
    public function studentCodes(array $studentIds): array
    {
        $codes = DB::table('fee_payments as payment')
            ->join('student_semester_fees as fee', 'fee.id', '=', 'payment.student_semester_fee_id')
            ->whereIn('fee.student_id', $studentIds)
            ->where('payment.invoice_key', 'like', 'S%-%')
            ->distinct()
            ->get(['fee.student_id', DB::raw("SUBSTRING_INDEX(payment.invoice_key, '-', 1) as code")])
            ->concat(DB::table('students')->whereIn('id', $studentIds)->where('civil_id', 'like', 'S%')->get(['id as student_id', 'civil_id as code']))
            ->filter(fn (object $row) => LedgerParty::isStudentCode($row->code));

        return $codes->groupBy('student_id')->map(fn (Collection $rows) => $rows->pluck('code')->unique()->values()->all())->all();
    }

    //--------------------------------------------------
    public function studentNames(array $codes): array
    {
        $codes = array_values(array_unique(array_filter($codes, LedgerParty::isStudentCode(...))));
        if (! $codes) {
            return [];
        }

        $ids = $this->studentIds($codes);
        $names = DB::table('student_translations')
            ->whereIn('student_id', array_unique($ids))
            ->orderByRaw('locale = ?', [app()->getLocale()])
            ->pluck('student_name', 'student_id');

        return array_filter(array_map(fn (int $id) => $names[$id] ?? null, $ids));
    }

    //--------------------------------------------------
    public function studentIds(array $codes): array
    {
        return DB::table('students')
            ->whereIn('civil_id', $codes)
            ->get(['id', 'civil_id as code'])
            ->concat(DB::table('fee_payments as payment')
                ->join('student_semester_fees as fee', 'fee.id', '=', 'payment.student_semester_fee_id')
                ->whereIn(DB::raw("SUBSTRING_INDEX(payment.invoice_key, '-', 1)"), $codes)
                ->distinct()
                ->get(['fee.student_id as id', DB::raw("SUBSTRING_INDEX(payment.invoice_key, '-', 1) as code")]))
            ->mapWithKeys(fn (object $row) => [$row->code => (int) $row->id])
            ->all();
    }

    //--------------------------------------------------
    /** @return string[] codes of the students with a name like this */
    private function codesOfNames(string $like): array
    {
        $ids = DB::table('student_translations')->where('student_name', 'like', $like)->distinct()->limit(200)->pluck('student_id')->all();

        return array_merge(...array_values($this->studentCodes($ids)) ?: [[]]);
    }
}
