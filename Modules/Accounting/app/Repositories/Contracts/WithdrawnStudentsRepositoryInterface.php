<?php

namespace Modules\Accounting\Repositories\Contracts;

use Closure;
use Illuminate\Support\Collection;
use Modules\Nursery\Models\StudentWithdrawalRequest;

interface WithdrawnStudentsRepositoryInterface
{
    public function transaction(Closure $work): mixed;

    /** @return Collection<int, object> the withdrawal requests, with the student, branch, guardian and reviewer */
    public function requests(): Collection;

    /**
     * Withdrawals of the registration forms file that have no request, with the same fields.
     *
     * @param string[] $moves categories of the students who only moved to another form
     */
    public function withdrawnForms(array $moves): Collection;

    public function pendingCount(): int;

    /** The request, locked until the transaction ends. */
    public function findForReview(int $id): StudentWithdrawalRequest;

    public function save(StudentWithdrawalRequest $request, array $values): void;

    /** Approved requests whose withdrawal date has come and whose student was not changed yet. */
    public function dueRequests(string $date): Collection;

    /**
     * @param int[] $studentIds
     * @return int[] those who are still enrolled
     */
    public function presentStudents(array $studentIds): array;

    public function withdrawStudent(int $studentId): void;

    /**
     * Posted lines of these students on the students' receivable, oldest first.
     *
     * @param string[] $codes
     * @return Collection<int, object> code, reference, debit, credit, description, narration, is_receipt, is_reversal
     */
    public function movements(array $codes): Collection;
}
