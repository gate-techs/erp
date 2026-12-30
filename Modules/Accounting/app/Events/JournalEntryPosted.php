<?php

namespace Modules\Accounting\Events;

use Modules\Accounting\Models\JournalEntry;

/** Sent inside the transaction that posts the entry: an error in a listener cancels the posting. */
class JournalEntryPosted
{
    public function __construct(public readonly JournalEntry $entry, public readonly ?int $userId) {}
}
