<?php

namespace Modules\Accounting\Repositories;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Models\VoucherFeePayment;
use Modules\Accounting\Repositories\Contracts\VoucherFeeRepositoryInterface;
use Modules\Accounting\Services\StudentBillingPostingService;
use Modules\Nursery\Models\FeePayment;

class VoucherFeeRepository implements VoucherFeeRepositoryInterface
{
    //--------------------------------------------------
    public function transaction(Closure $work): mixed
    {
        return DB::transaction($work);
    }

    //--------------------------------------------------
    public function unpaidOf(int $studentId, string $document): Collection
    {
        return $this->payments()
            ->where('invoice_key', $document)
            ->whereIn('student_semester_fee_id', DB::table('student_semester_fees')->select('id')->where('student_id', $studentId)->whereNull('deleted_at'))
            ->where('is_paid', false)
            ->where('is_cancelled', false)
            ->where('is_refunded', false)
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();
    }

    //--------------------------------------------------
    public function findPayment(int $id): ?FeePayment
    {
        return $this->payments()->find($id);
    }

    //--------------------------------------------------
    public function updatePayment(FeePayment $payment, array $data): void
    {
        $payment->forceFill($data)->save();
    }

    //--------------------------------------------------
    public function copyPayment(FeePayment $payment, array $data): FeePayment
    {
        $copy = $payment->replicate();
        $copy->forceFill($data)->save();

        return $copy;
    }

    //--------------------------------------------------
    public function deletePayment(FeePayment $payment): void
    {
        $payment->delete();
    }

    //--------------------------------------------------
    public function importedPaymentsOf(string $entryNumber): Collection
    {
        return $this->payments()
            ->where('transaction_id', $entryNumber)
            ->where('payment_method', StudentBillingPostingService::IMPORTED_METHOD)
            ->where('is_paid', true)
            ->get();
    }

    //--------------------------------------------------
    public function addLink(array $data): void
    {
        VoucherFeePayment::create($data);
    }

    //--------------------------------------------------
    public function linksOf(int $entryId): Collection
    {
        return VoucherFeePayment::query()->where('journal_entry_id', $entryId)->orderByDesc('id')->get();
    }

    //--------------------------------------------------
    public function deleteLinksOf(int $entryId): void
    {
        VoucherFeePayment::query()->where('journal_entry_id', $entryId)->delete();
    }

    //--------------------------------------------------
    /** The model reads two decimals only, and the amounts have three. */
    private function payments(): Builder
    {
        return FeePayment::query()->withCasts(['amount' => 'decimal:3'])->lockForUpdate();
    }
}
