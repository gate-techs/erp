<?php

namespace Modules\Accounting\Listeners;

use Modules\Accounting\Events\JournalEntryPosted;
use Modules\Accounting\Events\JournalEntryReversed;
use Modules\Accounting\Services\VoucherSettlementService;

/** Keeps the student fees and the purchase invoices equal to the vouchers, wherever these are posted or reversed. */
class SettleVoucherDocuments
{
    public function __construct(protected VoucherSettlementService $settlement) {}

    //--------------------------------------------------
    public function posted(JournalEntryPosted $event): void
    {
        $this->settlement->settle($event->entry, $event->userId);
    }

    //--------------------------------------------------
    public function reversed(JournalEntryReversed $event): void
    {
        $this->settlement->undo($event->entry);
    }
}
