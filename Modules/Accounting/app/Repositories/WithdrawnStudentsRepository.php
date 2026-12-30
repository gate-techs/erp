<?php

namespace Modules\Accounting\Repositories;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Repositories\Concerns\ReadsReceipts;
use Modules\Accounting\Repositories\Contracts\WithdrawnStudentsRepositoryInterface;
use Modules\Nursery\Models\Student;
use Modules\Nursery\Models\StudentWithdrawalRequest;

class WithdrawnStudentsRepository implements WithdrawnStudentsRepositoryInterface
{
    use ReadsReceipts;

    private const DETAILS = 'accounting_registration_form_details';

    /** students.status of a student who left. */
    private const LEFT = 2;

    //--------------------------------------------------
    public function transaction(Closure $work): mixed
    {
        return DB::transaction($work);
    }

    //--------------------------------------------------
    public function requests(): Collection
    {
        $locale = app()->getLocale();

        // The student's row is read even when it was deleted: the withdrawal is still theirs
        return DB::table('student_withdrawal_requests as request')
            ->join('students as student', 'student.id', '=', 'request.student_id')
            ->leftJoin('student_translations as name', fn ($join) => $join->on('name.student_id', '=', 'student.id')->where('name.locale', $locale))
            ->leftJoin('nursery_branch_translations as branch', fn ($join) => $join->on('branch.nursery_branch_id', '=', 'request.branch_id')->where('branch.locale', $locale))
            ->leftJoin('users as parent', 'parent.id', '=', 'request.parent_id')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'request.reviewed_by')
            ->leftJoin(self::DETAILS . ' as detail', 'detail.form_code', '=', 'request.form_code')
            ->whereNull('request.deleted_at')
            ->select('request.id', 'request.student_id', 'request.form_code', 'request.finance_status as status', 'request.withdrawal_date', 'request.reviewed_at')
            ->addSelect('request.reason_for_cancellation as reason', 'request.parental_financial_obligations', 'request.management_report', 'request.finance_note', 'request.rejection_reason')
            ->addSelect('student.civil_id', 'student.status as student_status', 'name.student_name as student', 'branch.name as branch', 'detail.stage', 'parent.name as guardian', 'reviewer.name as reviewer')
            ->selectRaw('COALESCE(request.date, DATE(request.created_at)) as request_date')
            ->get();
    }

    //--------------------------------------------------
    public function withdrawnForms(array $moves): Collection
    {
        return DB::table(self::DETAILS . ' as detail')
            ->leftJoin('accounting_cost_center_translations as branch', fn ($join) => $join
                ->on('branch.cost_center_id', '=', 'detail.cost_center_id')->where('branch.locale', app()->getLocale()))
            ->where('detail.is_withdrawal', true)
            ->where(fn ($category) => $category->whereNull('detail.category')->orWhereNotIn('detail.category', $moves))
            ->whereNotExists(fn ($request) => $request->from('student_withdrawal_requests as request')
                ->whereColumn('request.form_code', 'detail.form_code')
                ->whereNull('request.deleted_at'))
            ->select('detail.form_code', 'detail.student_code', 'detail.student_name as student', 'detail.withdrawal_date', 'detail.form_date as request_date')
            ->addSelect('detail.stage', 'detail.guardian_name as guardian', 'branch.name as branch')
            ->selectRaw('? as status', [StudentWithdrawalRequest::FINANCE_APPROVED])
            ->get();
    }

    //--------------------------------------------------
    public function pendingCount(): int
    {
        return StudentWithdrawalRequest::query()->where('finance_status', StudentWithdrawalRequest::FINANCE_PENDING)->count();
    }

    //--------------------------------------------------
    public function findForReview(int $id): StudentWithdrawalRequest
    {
        return StudentWithdrawalRequest::query()->lockForUpdate()->findOrFail($id);
    }

    //--------------------------------------------------
    public function save(StudentWithdrawalRequest $request, array $values): void
    {
        $request->fill($values)->save();
    }

    //--------------------------------------------------
    public function dueRequests(string $date): Collection
    {
        return StudentWithdrawalRequest::query()
            ->where('finance_status', StudentWithdrawalRequest::FINANCE_APPROVED)
            ->whereNotNull('reviewed_at')
            ->whereNull('applied_at')
            ->where('withdrawal_date', '<=', $date)
            ->lockForUpdate()
            ->get();
    }

    //--------------------------------------------------
    public function presentStudents(array $studentIds): array
    {
        return Student::query()->whereIn('id', $studentIds)->where('status', '!=', self::LEFT)->pluck('id')->all();
    }

    //--------------------------------------------------
    public function withdrawStudent(int $studentId): void
    {
        Student::query()->whereKey($studentId)->update(['status' => self::LEFT]);
    }

    //--------------------------------------------------
    public function movements(array $codes): Collection
    {
        return DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->whereNull('je.deleted_at')
            ->where('je.status', JournalEntryStatus::POSTED->value)
            ->whereIn('jel.account_id', Account::query()->select('id')->whereIn('code', config('accounting.registration_forms.accounts.receivable')))
            ->whereIn('jel.partner_name', $codes)
            ->orderBy('je.entry_date')
            ->orderBy('jel.id')
            ->select('jel.partner_name as code', 'je.reference', 'jel.debit', 'jel.credit', 'jel.description', 'je.narration', 'je.is_reversal')
            ->selectRaw("({$this->isReceipt()}) as is_receipt")
            ->get();
    }
}
