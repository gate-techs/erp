<?php

namespace Modules\Accounting\Http\Controllers;

use Modules\Accounting\Enums\VoucherType;

class PaymentVoucherController extends VoucherController
{
    //--------------------------------------------------
    protected function type(): VoucherType
    {
        return VoucherType::PAYMENT;
    }
}
