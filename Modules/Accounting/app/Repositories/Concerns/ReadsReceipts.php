<?php

namespace Modules\Accounting\Repositories\Concerns;

use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Models\Journal;

/** Knows the receipts in "je" (journal_entries): the receipt vouchers, and the old books' entries of their journal. */
trait ReadsReceipts
{
    protected function isReceipt(): string
    {
        $journals = once(fn () => Journal::query()->where('code', config('accounting.vouchers.journals.receipt'))->pluck('id'))
            ->map(fn ($id) => (int) $id)->implode(',') ?: '0';

        return sprintf(
            "je.entry_type = '%s' OR (je.entry_type = '%s' AND je.journal_id IN (%s))",
            JournalEntryType::RECEIPT->value, JournalEntryType::MANUAL->value, $journals
        );
    }
}
