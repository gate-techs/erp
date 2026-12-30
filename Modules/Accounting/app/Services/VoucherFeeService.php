<?php

namespace Modules\Accounting\Services;

use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Repositories\Contracts\VoucherFeeRepositoryInterface;
use Modules\Nursery\Models\FeePayment;

/** Keeps the installments of the student fees equal to the receipt vouchers. The entry is the source, so nothing is posted here. */
class VoucherFeeService
{
    private const PENDING = ['payment_method' => 'Pending', 'payment_status' => 'UNPAID'];

    public function __construct(
        protected VoucherFeeRepositoryInterface $repository
    ) {}

    //--------------------------------------------------
    /**
     * Pays the installments of a fee document, oldest first. The last one is split when the money does not cover it.
     *
     * @return float what found an installment to pay
     */
    public function recordReceipt(int $studentId, string $document, float $amount, JournalEntry $entry): float
    {
        return $this->repository->transaction(function () use ($studentId, $document, $amount, $entry) {
            $left = round($amount, 3);
            $paid = [
                'payment_date' => $entry->entry_date->toDateString(),
                'transaction_id' => $entry->entry_number,
                'ref_id' => $entry->reference === $entry->entry_number ? null : $entry->reference,
                'payment_method' => StudentBillingPostingService::VOUCHER_METHOD,
                'payment_status' => 'PAID',
                'is_paid' => true,
            ];

            foreach ($this->repository->unpaidOf($studentId, $document) as $installment) {
                if ($left <= 0) {
                    break;
                }

                $share = min($left, round((float) $installment->amount, 3));
                $isSplit = $share < round((float) $installment->amount, 3);
                $link = [
                    'journal_entry_id' => $entry->id,
                    'due_date' => $installment->payment_date,
                    'payment_method' => $installment->payment_method,
                    'payment_status' => $installment->payment_status,
                ];

                if ($isSplit) {
                    $payment = $this->repository->copyPayment($installment, $paid + ['amount' => $share]);
                    $this->repository->updatePayment($installment, ['amount' => round((float) $installment->amount - $share, 3)]);
                } else {
                    $this->repository->updatePayment($payment = $installment, $paid);
                }

                $this->repository->addLink($link + ['fee_payment_id' => $payment->id, 'split_from_id' => $isSplit ? $installment->id : null]);
                $left = round($left - $share, 3);
            }

            return round($amount - $left, 3);
        });
    }

    //--------------------------------------------------
    /** The receipt was reversed, so what it paid is due again. */
    public function removeReceipt(JournalEntry $entry): void
    {
        $this->repository->transaction(function () use ($entry) {
            foreach ($this->repository->linksOf($entry->id) as $link) {
                $payment = $this->repository->findPayment($link->fee_payment_id);
                $rest = $link->split_from_id ? $this->repository->findPayment($link->split_from_id) : null;

                if ($payment && $rest && ! $rest->is_paid) {
                    $this->repository->updatePayment($rest, ['amount' => round((float) $rest->amount + (float) $payment->amount, 3)]);
                    $this->repository->deletePayment($payment);
                } elseif ($payment) {
                    $this->makeDue($payment, $link->due_date?->toDateString(), ['payment_method' => $link->payment_method, 'payment_status' => $link->payment_status]);
                }
            }
            $this->repository->deleteLinksOf($entry->id);

            // The receipts of the old books have no links: their number is on what they paid
            foreach ($this->repository->importedPaymentsOf($entry->entry_number) as $payment) {
                $this->makeDue($payment, $payment->payment_date, self::PENDING);
            }
        });
    }

    //--------------------------------------------------
    private function makeDue(FeePayment $payment, mixed $dueDate, array $state): void
    {
        $this->repository->updatePayment($payment, $state + [
            'payment_date' => $dueDate,
            'transaction_id' => null,
            'ref_id' => null,
            'is_paid' => false,
        ]);
    }
}
