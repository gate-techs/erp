<?php

namespace Modules\Accounting\Repositories;

use Illuminate\Support\Collection;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Repositories\Concerns\QueriesLedgerLines;
use Modules\Accounting\Repositories\Contracts\StatementRepositoryInterface;

class StatementRepository implements StatementRepositoryInterface
{
    use QueriesLedgerLines;

    private const PARTS = [
        'cost_center' => 'journal_entry_lines.cost_center_id',
    ];

    //--------------------------------------------------
    public function accounts(?int $entityId): Collection
    {
        return Account::query()
            ->with('translations')
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->orderBy('code')
            ->get()
            ->toBase()
            ->keyBy('id');
    }

    //--------------------------------------------------
    public function sums(array $filters, array $periods, ?string $by = null, bool $withClosing = true): Collection
    {
        $cases = '';
        $dates = [];

        foreach ($periods as $index => [$from, $to]) {
            $cases .= $from
                ? " WHEN journal_entries.entry_date BETWEEN ? AND ? THEN {$index}"
                : " WHEN journal_entries.entry_date <= ? THEN {$index}";
            array_push($dates, ...array_filter([$from, $to]));
        }

        $starts = array_column($periods, 0);
        $part = self::PARTS[$by] ?? 'NULL';

        return $this->ledgerLines($filters)
            ->where('journal_entries.entry_date', '<=', max(array_column($periods, 1)))
            ->when(! in_array(null, $starts, true), fn ($q) => $q->where('journal_entries.entry_date', '>=', min($starts)))
            ->when(! $withClosing, fn ($q) => $q->where('journal_entries.entry_type', '!=', JournalEntryType::CLOSING->value))
            ->selectRaw("journal_entry_lines.account_id, CASE{$cases} END as period, {$part} as part", $dates)
            ->selectRaw('SUM(journal_entry_lines.debit) - SUM(journal_entry_lines.credit) as net')
            ->groupBy('journal_entry_lines.account_id', 'period', 'part')
            ->havingNotNull('period')
            ->get();
    }
}
