<?php

namespace Modules\Accounting\Repositories\Contracts;

use Closure;
use Illuminate\Support\Collection;
use Modules\Accounting\Models\VoucherFeePayment;
use Modules\Nursery\Models\FeePayment;

/** The installments of the student fees (fee_payments) that the receipt vouchers pay. */
interface VoucherFeeRepositoryInterface
{
    public function transaction(Closure $work): mixed;

    /** @return Collection<int, FeePayment> unpaid installments of a fee document, oldest first, locked */
    public function unpaidOf(int $studentId, string $document): Collection;

    public function findPayment(int $id): ?FeePayment;

    public function updatePayment(FeePayment $payment, array $data): void;

    /** A new installment with the fields of another one. */
    public function copyPayment(FeePayment $payment, array $data): FeePayment;

    public function deletePayment(FeePayment $payment): void;

    /** @return Collection<int, FeePayment> installments that a receipt of the old books paid */
    public function importedPaymentsOf(string $entryNumber): Collection;

    public function addLink(array $data): void;

    /** @return Collection<int, VoucherFeePayment> last one first */
    public function linksOf(int $entryId): Collection;

    public function deleteLinksOf(int $entryId): void;
}
