<?php

namespace Modules\Nursery\Services;

use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Nursery\Models\FeePayment;
use Modules\Nursery\Models\NurseryBranch;
use Modules\Nursery\Models\SemesterFee;
use Modules\Nursery\Models\Student;
use Modules\Nursery\Models\StudentSemesterFee;
use Modules\Nursery\Repositories\Contracts\StudentSemesterFeeRepositoryInterface;

class StudentSemesterFeeService
{
    public function __construct(
        protected StudentSemesterFeeRepositoryInterface $studentFeeRepo
    ) {}

    /**
     * Get DataTable query with applied filters.
     *
     * @param array<string, mixed> $filters
     */
    public function getDataTableQuery(array $filters = []): Builder
    {
        return $this->studentFeeRepo->getDataTableQuery($filters);
    }

    /**
     * Batch-load localized student names keyed by student_id.
     *
     * @return array<int, string>
     */
    public function getStudentNamesMap(?string $locale = null): array
    {
        $locale = $locale ?? app()->getLocale();
        $rows = DB::table('student_translations')
            ->select('student_id', 'locale', 'student_name')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            if (!$row->student_id || !$row->student_name) {
                continue;
            }
            if (!isset($map[$row->student_id]) || $row->locale === $locale) {
                $map[$row->student_id] = $row->student_name;
            }
        }

        return $map;
    }

    /**
     * Get dropdown options for filters & offcanvas form.
     *
     * @return array<string, mixed>
     */
    public function getFormOptions(): array
    {
        $locale = app()->getLocale();
        $studentNames = $this->getStudentNamesMap($locale);

        $students = Student::select('id', 'civil_id', 'parent_id')
            ->orderBy('id', 'desc')
            ->get()
            ->map(fn (Student $s) => (object) [
                'id'       => $s->id,
                'name'     => $studentNames[$s->id] ?? ('#' . $s->id),
                'civil_id' => $s->civil_id,
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $semesterFees = SemesterFee::with('translations')
            ->orderBy('sort')
            ->orderBy('id', 'desc')
            ->get()
            ->map(fn (SemesterFee $f) => (object) [
                'id'    => $f->id,
                'title' => $f->translate($locale)?->title
                    ?? $f->translate('ar')?->title
                    ?? $f->translate('en')?->title
                    ?? ('#' . $f->id),
                'fee'   => $f->fee,
            ]);

        $branches = NurseryBranch::with('translations')->orderBy('id')->get();
        $totalCount = $this->studentFeeRepo->countAll();

        return compact('students', 'semesterFees', 'branches', 'totalCount');
    }

    /**
     * Find a student semester fee by ID.
     */
    public function getById(int $id): ?StudentSemesterFee
    {
        return $this->studentFeeRepo->findById($id);
    }

    /**
     * Create a new student semester fee record.
     *
     * @param array<string, mixed> $validated
     */
    public function create(array $validated, int $userId): StudentSemesterFee
    {
        return DB::transaction(function () use ($validated, $userId) {
            $student = Student::find($validated['student_id']);

            return $this->studentFeeRepo->create([
                'student_id'      => (int) $validated['student_id'],
                'semester_fee_id' => (int) $validated['semester_fee_id'],
                'months_count'    => (int) $validated['months_count'],
                'user_id'         => $student?->parent_id,
                'created_by'      => $userId,
                'updated_by'      => $userId,
            ]);
        });
    }

    /**
     * Update an existing student semester fee record.
     *
     * @param array<string, mixed> $validated
     * @throws Exception
     */
    public function update(int $id, array $validated, int $userId): StudentSemesterFee
    {
        $studentFee = $this->studentFeeRepo->findById($id);
        if (!$studentFee) {
            throw new Exception(__('Student fee record not found.'));
        }

        return DB::transaction(function () use ($studentFee, $validated, $userId) {
            $student = Student::find($validated['student_id']);

            return $this->studentFeeRepo->update($studentFee, [
                'student_id'      => (int) $validated['student_id'],
                'semester_fee_id' => (int) $validated['semester_fee_id'],
                'months_count'    => (int) $validated['months_count'],
                'user_id'         => $student?->parent_id ?? $studentFee->user_id,
                'updated_by'      => $userId,
            ]);
        });
    }

    /**
     * Soft-delete a student semester fee record.
     *
     * @throws Exception
     */
    public function delete(int $id, int $userId): bool
    {
        $studentFee = $this->studentFeeRepo->findById($id);
        if (!$studentFee) {
            throw new Exception(__('Student fee record not found.'));
        }

        return DB::transaction(function () use ($studentFee, $userId) {
            $studentFee->update(['deleted_by' => $userId]);

            return $this->studentFeeRepo->delete($studentFee);
        });
    }

    /**
     * Record a payment against a student semester fee.
     *
     * @param array<string, mixed> $validated
     * @throws Exception
     */
    public function addPayment(int $id, array $validated): FeePayment
    {
        $studentFee = $this->studentFeeRepo->findById($id);
        if (!$studentFee) {
            throw new Exception(__('Student fee record not found.'));
        }

        return DB::transaction(function () use ($studentFee, $validated) {
            $isPaid = ($validated['payment_status'] ?? 'PAID') === 'PAID';

            return $this->studentFeeRepo->addPayment($studentFee, [
                'user_id'        => $studentFee->user_id ?? $studentFee->student?->parent_id,
                'amount'         => (float) $validated['amount'],
                'payment_date'   => $validated['payment_date'] ?? now()->toDateString(),
                'invoice_key'    => $validated['invoice_key'] ?? null,
                'payment_id'     => $validated['payment_id'] ?? null,
                'transaction_id' => $validated['transaction_id'] ?? null,
                'ref_id'         => $validated['ref_id'] ?? null,
                'track_id'       => $validated['track_id'] ?? null,
                'payment_method' => $validated['payment_method'] ?? 'Cash',
                'payment_status' => $isPaid ? 'PAID' : 'UNPAID',
                'is_paid'        => $isPaid ? 1 : 0,
                'is_cancelled'   => 0,
                'is_refunded'    => 0,
            ]);
        });
    }

    /**
     * Get DataTable query for payments of a specific student semester fee.
     *
     * @param array<string, mixed> $filters
     */
    public function getPaymentsQuery(int $studentFeeId, array $filters = []): Builder
    {
        return $this->studentFeeRepo->getPaymentsQuery($studentFeeId, $filters);
    }

    /**
     * Find a single payment by ID (ensuring it belongs to the student fee).
     */
    public function getPaymentById(int $studentFeeId, int $paymentId): ?FeePayment
    {
        $payment = $this->studentFeeRepo->findPaymentById($paymentId);
        if (!$payment || (int) $payment->student_semester_fee_id !== $studentFeeId) {
            return null;
        }

        return $payment;
    }

    /**
     * Update an existing payment.
     *
     * @param array<string, mixed> $validated
     * @throws Exception
     */
    public function updatePayment(int $studentFeeId, int $paymentId, array $validated): FeePayment
    {
        $payment = $this->getPaymentById($studentFeeId, $paymentId);
        if (!$payment) {
            throw new Exception(__('Payment record not found.'));
        }

        return DB::transaction(function () use ($payment, $validated) {
            $isPaid = ($validated['payment_status'] ?? 'PAID') === 'PAID';

            return $this->studentFeeRepo->updatePayment($payment, [
                'amount'         => (float) $validated['amount'],
                'payment_date'   => $validated['payment_date'] ?? $payment->payment_date,
                'invoice_key'    => $validated['invoice_key'] ?? $payment->invoice_key,
                'payment_id'     => $validated['payment_id'] ?? $payment->payment_id,
                'transaction_id' => $validated['transaction_id'] ?? $payment->transaction_id,
                'ref_id'         => $validated['ref_id'] ?? $payment->ref_id,
                'track_id'       => $validated['track_id'] ?? $payment->track_id,
                'payment_method' => $validated['payment_method'] ?? $payment->payment_method,
                'payment_status' => $isPaid ? 'PAID' : 'UNPAID',
                'is_paid'        => $isPaid ? 1 : 0,
            ]);
        });
    }

    /**
     * Delete a payment.
     *
     * @throws Exception
     */
    public function deletePayment(int $studentFeeId, int $paymentId): bool
    {
        $payment = $this->getPaymentById($studentFeeId, $paymentId);
        if (!$payment) {
            throw new Exception(__('Payment record not found.'));
        }

        return $this->studentFeeRepo->deletePayment($payment);
    }
}
