<?php

namespace Modules\Nursery\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FeePayment extends Model
{
    use SoftDeletes;

    protected $table = 'fee_payments';

    protected $fillable = [
        'student_semester_fee_id',
        'user_id',
        'amount',
        'payment_date',
        'invoice_key',
        'payment_id',
        'transaction_id',
        'ref_id',
        'track_id',
        'payment_method',
        'payment_status',
        'is_paid',
        'is_cancelled',
        'is_refunded',
    ];

    protected $casts = [
        'amount'       => 'decimal:2',
        'payment_date' => 'date',
        'is_paid'      => 'boolean',
        'is_cancelled' => 'boolean',
        'is_refunded'  => 'boolean',
    ];

    public function studentSemesterFee(): BelongsTo
    {
        return $this->belongsTo(StudentSemesterFee::class, 'student_semester_fee_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
