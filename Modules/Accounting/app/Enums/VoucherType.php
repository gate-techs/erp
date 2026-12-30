<?php

namespace Modules\Accounting\Enums;

/** Money that came in (receipt) or went out (payment). */
enum VoucherType: string
{
    case RECEIPT = 'receipt';
    case PAYMENT = 'payment';

    //--------------------------------------------------
    public function entryType(): JournalEntryType
    {
        return $this === self::RECEIPT ? JournalEntryType::RECEIPT : JournalEntryType::PAYMENT;
    }

    //--------------------------------------------------
    /** The side of the cash or bank account; the party has the other one. */
    public function moneySide(): string
    {
        return $this === self::RECEIPT ? 'debit' : 'credit';
    }

    //--------------------------------------------------
    public function partySide(): string
    {
        return $this === self::RECEIPT ? 'credit' : 'debit';
    }

    //--------------------------------------------------
    /** Name of the screen in its routes and its permissions. */
    public function screen(): string
    {
        return "accounting.{$this->value}-vouchers";
    }

    //--------------------------------------------------
    public function label(): string
    {
        return $this->entryType()->label();
    }

    //--------------------------------------------------
    public function pluralLabel(): string
    {
        return $this === self::RECEIPT ? __('Receipt vouchers') : __('Payment vouchers');
    }
}
