<?php

namespace Modules\Nursery\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Nursery\Models\FeePayment;
use Modules\Nursery\Models\StudentSemesterFee;
use Modules\Nursery\Repositories\Contracts\StudentSemesterFeeRepositoryInterface;

class StudentSemesterFeeRepository implements StudentSemesterFeeRepositoryInterface
{
    public function getDataTableQuery(array $filters = []): Builder
    {
        $query = StudentSemesterFee::query()
            ->with([
                'student',
                'semesterFee.translations',
                'semesterFee.branch.translations',
                'creator',
            ])
            ->withCount('payments')
            ->orderBy('id', 'desc');

        if (!empty($filters['student_id'])) {
            $query->where('student_id', $filters['student_id']);
        }

        if (!empty($filters['semester_fee_id'])) {
            $query->where('semester_fee_id', $filters['semester_fee_id']);
        }

        if (!empty($filters['branch_id'])) {
            $query->whereHas('semesterFee', fn (Builder $q) => $q->where('branch_id', $filters['branch_id']));
        }

        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $matchingStudentIds = DB::table('student_translations')
                ->where('student_name', 'like', "%{$search}%")
                ->pluck('student_id')
                ->unique()
                ->all();

            $query->where(function (Builder $q) use ($search, $matchingStudentIds) {
                $q->whereHas('semesterFee.translations', function (Builder $tq) use ($search) {
                    $tq->where('title', 'like', "%{$search}%");
                })
                ->orWhereHas('student', function (Builder $sq) use ($search) {
                    $sq->where('civil_id', 'like', "%{$search}%");
                });

                if (!empty($matchingStudentIds)) {
                    $q->orWhereIn('student_id', $matchingStudentIds);
                }
            });
        }

        return $query;
    }

    public function findById(
        int $id,
        array $with = ['student', 'semesterFee.translations', 'creator', 'payments']
    ): ?StudentSemesterFee {
        return StudentSemesterFee::with($with)->withCount('payments')->find($id);
    }

    public function create(array $data): StudentSemesterFee
    {
        return StudentSemesterFee::create($data);
    }

    public function update(StudentSemesterFee $studentFee, array $data): StudentSemesterFee
    {
        $studentFee->update($data);

        return $studentFee->fresh(['student', 'semesterFee.translations', 'creator']);
    }

    public function delete(StudentSemesterFee $studentFee): bool
    {
        return (bool) $studentFee->delete();
    }

    public function addPayment(StudentSemesterFee $studentFee, array $data): FeePayment
    {
        return $studentFee->payments()->create($data);
    }

    public function getPaymentsQuery(int $studentFeeId, array $filters = []): Builder
    {
        $query = FeePayment::query()
            ->with(['user'])
            ->where('student_semester_fee_id', $studentFeeId)
            ->orderBy('id', 'desc');

        if (isset($filters['is_paid']) && $filters['is_paid'] !== '' && $filters['is_paid'] !== null) {
            $query->where('is_paid', (int) $filters['is_paid']);
        }

        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function (Builder $q) use ($search) {
                $q->where('invoice_key', 'like', "%{$search}%")
                    ->orWhere('payment_id', 'like', "%{$search}%")
                    ->orWhere('transaction_id', 'like', "%{$search}%")
                    ->orWhere('ref_id', 'like', "%{$search}%")
                    ->orWhere('track_id', 'like', "%{$search}%")
                    ->orWhere('payment_method', 'like', "%{$search}%")
                    ->orWhere('payment_status', 'like', "%{$search}%")
                    ->orWhere('amount', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    public function findPaymentById(int $paymentId): ?FeePayment
    {
        return FeePayment::with(['studentSemesterFee.student', 'studentSemesterFee.semesterFee.translations', 'user'])
            ->find($paymentId);
    }

    public function updatePayment(FeePayment $payment, array $data): FeePayment
    {
        $payment->update($data);

        return $payment->fresh(['user']);
    }

    public function deletePayment(FeePayment $payment): bool
    {
        return (bool) $payment->delete();
    }

    public function countAll(): int
    {
        return StudentSemesterFee::count();
    }
}
