<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;

/** An installment of the student fees that a receipt voucher paid, with what is needed to make it due again. */
class VoucherFeePayment extends Model
{
    protected $table = 'accounting_voucher_fee_payments';

    protected $fillable = ['journal_entry_id', 'fee_payment_id', 'split_from_id', 'due_date', 'payment_method', 'payment_status'];

    protected $casts = [
        'journal_entry_id' => 'integer',
        'fee_payment_id' => 'integer',
        'split_from_id' => 'integer',
        'due_date' => 'date',
    ];
}
