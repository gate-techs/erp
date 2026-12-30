<?php

namespace Modules\Accounting\Http\Controllers;

use Modules\Accounting\Enums\VoucherType;

class ReceiptVoucherController extends VoucherController
{
    //--------------------------------------------------
    protected function type(): VoucherType
    {
        return VoucherType::RECEIPT;
    }
}
