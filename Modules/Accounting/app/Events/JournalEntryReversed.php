<?php

namespace Modules\Accounting\Events;

use Modules\Accounting\Models\JournalEntry;

/** Sent inside the transaction that reverses the entry. "entry" is the one that was reversed. */
class JournalEntryReversed
{
    public function __construct(public readonly JournalEntry $entry, public readonly ?int $userId) {}
}
