<?php

namespace Modules\Nursery\Repositories\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Nursery\Models\FeePayment;
use Modules\Nursery\Models\StudentSemesterFee;

interface StudentSemesterFeeRepositoryInterface
{
    /**
     * Get filtered base query for DataTables.
     *
     * @param array<string, mixed> $filters
     */
    public function getDataTableQuery(array $filters = []): Builder;

    /**
     * Find a student semester fee by ID.
     *
     * @param array<int, string> $with
     */
    public function findById(int $id, array $with = ['student', 'semesterFee.translations', 'creator', 'payments']): ?StudentSemesterFee;

    /**
     * Create a new student semester fee record.
     *
     * @param array<string, mixed> $data
     */
    public function create(array $data): StudentSemesterFee;

    /**
     * Update an existing student semester fee record.
     *
     * @param array<string, mixed> $data
     */
    public function update(StudentSemesterFee $studentFee, array $data): StudentSemesterFee;

    /**
     * Soft-delete a student semester fee record.
     */
    public function delete(StudentSemesterFee $studentFee): bool;

    /**
     * Record a new payment against a student semester fee.
     *
     * @param array<string, mixed> $data
     */
    public function addPayment(StudentSemesterFee $studentFee, array $data): FeePayment;

    /**
     * Get DataTable query for payments of a specific student semester fee.
     *
     * @param array<string, mixed> $filters
     */
    public function getPaymentsQuery(int $studentFeeId, array $filters = []): Builder;

    /**
     * Find a payment by ID.
     */
    public function findPaymentById(int $paymentId): ?FeePayment;

    /**
     * Update an existing payment.
     *
     * @param array<string, mixed> $data
     */
    public function updatePayment(FeePayment $payment, array $data): FeePayment;

    /**
     * Soft-delete a payment.
     */
    public function deletePayment(FeePayment $payment): bool;

    /**
     * Count total student semester fee records.
     */
    public function countAll(): int;
}
