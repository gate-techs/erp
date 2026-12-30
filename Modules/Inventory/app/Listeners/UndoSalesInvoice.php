<?php

namespace Modules\Inventory\Listeners;

use Modules\Accounting\Events\JournalEntryReversed;
use Modules\Inventory\Services\SalesInvoiceService;

/** Cancels the sales invoice of a reversed entry, wherever the entry is reversed. */
class UndoSalesInvoice
{
    public function __construct(protected SalesInvoiceService $sales) {}

    //------------------------------------------
    public function reversed(JournalEntryReversed $event): void
    {
        $this->sales->undoEntry($event->entry);
    }
}
